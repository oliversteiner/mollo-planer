<?php

namespace App\GraphQL\Mutations;

use App\Enums\IdeaKind;
use App\Enums\IdeaState;
use App\GraphQL\Concerns\ResolvesViewer;
use App\Models\Idea;
use App\Models\Project;
use App\Models\Template;
use App\Models\Todo;
use App\Models\User;
use App\Planer\IdeaDraft;
use App\Services\Deletion;
use App\Services\IdeaChangeLog;
use App\Services\IdeaProposals;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Nuwave\Lighthouse\Support\Contracts\GraphQLContext;

/**
 * Ideas (docs/auftrag-m6.md §2.3). The rights are checked by @can (create: ideas.create, the rest: the author);
 * the author comes from the login. A project can only be one the person sees. The draft is checked against the
 * schema and stored canonical. Ideas are no change of a plan.
 *
 * Proposals (Auftrag 83): createIdea with addressedToEmail and kind addresses the idea to a person; the draft is
 * checked by a dry run as that person would adopt it, and an error keeps the idea from being made. adoptIdea and
 * discardIdea are for proposals; App\Services\IdeaProposals does the work.
 */
class IdeaMutations
{
    use ResolvesViewer;

    public function __construct(private readonly Deletion $deletion, private readonly IdeaProposals $proposals) {}

    /**
     * @param  array{input: array{title: string, description?: array<string, mixed>|null, projectId?: int|string|null, visibleToProject?: bool|null, draft?: string|null, addressedToEmail?: string|null, kind?: string|null}}  $args
     *
     * @throws ValidationException
     */
    public function create(mixed $root, array $args, GraphQLContext $context): Idea
    {
        $viewer = $this->viewer($context);
        $input = $args['input'];
        $kind = isset($input['kind']) ? IdeaKind::from($input['kind']) : null;
        $email = trim((string) ($input['addressedToEmail'] ?? ''));

        if ($email === '' && $kind !== null) {
            throw ValidationException::withMessages(['input.kind' => __('ideas.proposal.kind_without_recipient')]);
        }

        $idea = new Idea(['title' => trim($input['title']), 'description' => $input['description'] ?? null, 'draft' => IdeaDraft::normalize($input['draft'] ?? null)]);
        $idea->user_id = $viewer->getKey();
        $idea->project_id = $this->projectId($viewer, $input['projectId'] ?? null);
        $idea->visible_to_project = $this->sharedFlag($idea->project_id, $input['visibleToProject'] ?? false);

        if ($email === '') {
            $idea->save();

            return $idea;
        }

        // The limit counts under a lock of the author's row: two proposals at once cannot both be the tenth.
        return DB::transaction(function () use ($idea, $viewer, $email, $kind): Idea {
            $viewer->newQuery()->whereKey($viewer->getKey())->lockForUpdate()->first();
            $this->proposals->assertRoom($viewer);

            $project = $idea->project_id === null ? null : Project::query()->find($idea->project_id);
            $recipient = $this->proposals->recipient($viewer, $email, $kind, $project);
            $this->assertDraft($idea, $kind, $project, $recipient);

            $idea->addressed_to_user_id = $recipient->getKey();
            $idea->kind = $kind;
            $idea->save();

            return $idea;
        });
    }

    /**
     * @param  array{id: int|string, input: array<string, mixed>}  $args
     *
     * @throws ValidationException
     */
    public function update(mixed $root, array $args, GraphQLContext $context): Idea
    {
        $idea = Idea::query()->findOrFail($args['id']);
        $input = $args['input'];

        // Somebody else saved in the meantime: nothing is overwritten unseen; the message names the current state.
        if (isset($input['ifUpdatedAt']) && $idea->updated_at !== null && ! $idea->updated_at->equalTo(Carbon::parse($input['ifUpdatedAt']))) {
            throw ValidationException::withMessages(['input.ifUpdatedAt' => __('ideas.conflict', ['at' => $idea->updated_at->toIso8601String()])]);
        }

        if (array_key_exists('title', $input)) {
            $idea->title = trim((string) $input['title']);
        }

        if (array_key_exists('description', $input)) {
            $idea->description = $input['description'];
        }

        if (array_key_exists('draft', $input)) {
            $idea->draft = IdeaDraft::normalize($input['draft']);
        }

        if (array_key_exists('projectId', $input)) {
            $idea->project_id = $this->projectId($this->viewer($context), $input['projectId']);
        }

        if (array_key_exists('visibleToProject', $input) || $idea->isDirty('project_id')) {
            // Without a project the idea is private again; asking for «shown» without one is an error.
            $idea->visible_to_project = $this->sharedFlag($idea->project_id, array_key_exists('visibleToProject', $input) ? $input['visibleToProject'] : ($idea->project_id !== null && $idea->visible_to_project));
        }

        // A proposal stays one that its recipient can adopt (Auftrag 83).
        if ($idea->isProposal() && $idea->isDirty(['draft', 'project_id', 'title']) && $idea->kind !== null && $idea->addressedTo !== null) {
            $project = $idea->project_id === null ? null : Project::query()->find($idea->project_id);

            if ($idea->kind === IdeaKind::PLAN && $project === null) {
                throw ValidationException::withMessages(['input.projectId' => __('ideas.proposal.project_required')]);
            }

            $this->assertDraft($idea, $idea->kind, $project, $idea->addressedTo);
        }

        $fields = array_keys($idea->getDirty());
        $idea->save();
        IdeaChangeLog::record($idea, $this->viewer($context), $fields);

        return $idea;
    }

    /**
     * @param  array{id: int|string, status: string, reason?: string|null}  $args
     */
    public function setStatus(mixed $root, array $args, GraphQLContext $context): Idea
    {
        $idea = Idea::query()->findOrFail($args['id']);
        $state = IdeaState::from($args['status']);

        $idea->status = $state;
        $idea->adopted_at = $state === IdeaState::ADOPTED ? ($idea->adopted_at ?? now()) : null;

        // Adopted goes to the archive; no longer adopted, it is not implemented either. Bringing it back from the archive
        // is up to the person (Auftrag 110).
        if ($state === IdeaState::ADOPTED && $idea->isDirty('status')) {
            $idea->archived_at = now();
        } elseif ($state !== IdeaState::ADOPTED) {
            $idea->implemented_ref = null;
            $idea->implemented_at = null;
        }

        // The reason belongs to the discarding; reopening takes it away (Auftrag 121 D8).
        if ($state === IdeaState::DISCARDED) {
            $reason = trim((string) ($args['reason'] ?? ''));
            $idea->discard_reason = $reason === '' ? null : $reason;
            $idea->discarded_at = $idea->isDirty('status') ? now() : $idea->discarded_at;
            $idea->discarded_by_user_id = $this->viewer($context)->getKey();
        } else {
            $idea->discard_reason = null;
            $idea->discarded_at = null;
            $idea->discarded_by_user_id = null;
        }
        $fields = array_keys($idea->getDirty());
        $idea->save();
        IdeaChangeLog::record($idea, $this->viewer($context), $fields);

        return $idea;
    }

    /**
     * adoptIdea: the policy (adopt) has let the recipient through. With dryRun the preview of the dialog. With
     * projectId a proposal for a new project goes into that existing project instead (Auftrag 121 I-1); the project
     * must be one the viewer sees. With templateId a new project gets the labels of that template when the draft has
     * none (Auftrag 147); everyone signed in sees all templates.
     *
     * @param  array{id: int|string, projectId?: int|string|null, projectName?: string|null, templateId?: int|string|null, dryRun?: bool|null}  $args
     * @return array<string, mixed>
     *
     * @throws ValidationException
     */
    public function adopt(mixed $root, array $args, GraphQLContext $context): array
    {
        $viewer = $this->viewer($context);
        $idea = Idea::query()->findOrFail($args['id']);
        $into = isset($args['projectId'])
            ? Project::query()->visibleTo($viewer)->find($args['projectId']) ?? throw new AuthorizationException
            : null;

        if (isset($args['templateId']) && ($into !== null || $idea->kind === IdeaKind::PLAN)) {
            throw ValidationException::withMessages(['templateId' => __('ideas.proposal.template_new_project')]);
        }

        $template = isset($args['templateId']) ? Template::query()->findOrFail($args['templateId']) : null;

        return $this->proposals->adopt($idea, $viewer, $args['projectName'] ?? null, (bool) ($args['dryRun'] ?? false), $into, $template)->forGraphQL();
    }

    /**
     * discardIdea: the recipient or the author of an open proposal; the reason goes to the author.
     *
     * @param  array{id: int|string, reason?: string|null}  $args
     */
    public function discard(mixed $root, array $args, GraphQLContext $context): Idea
    {
        return $this->proposals->discard(Idea::query()->findOrFail($args['id']), $this->viewer($context), $args['reason'] ?? null);
    }

    /**
     * @param  array{id: int|string}  $args
     */
    public function archive(mixed $root, array $args, GraphQLContext $context): Idea
    {
        $idea = Idea::query()->findOrFail($args['id']);

        // Archived already: the first time stays.
        return $this->saveArchive($idea, $idea->archived_at ?? now(), $context);
    }

    /**
     * The status stays as it is.
     *
     * @param  array{id: int|string}  $args
     */
    public function unarchive(mixed $root, array $args, GraphQLContext $context): Idea
    {
        return $this->saveArchive(Idea::query()->findOrFail($args['id']), null, $context);
    }

    /**
     * markIdeaImplemented (Auftrag 110): the idea was done without adopting it here. It needs a reference or a todo that
     * belongs to it, so that the archive can say with what. Fields that are not given stay as they are.
     *
     * @param  array{id: int|string, implementedRef?: string|null, implementedAt?: Carbon|null, todoId?: int|string|null}  $args
     *
     * @throws ValidationException
     */
    public function markImplemented(mixed $root, array $args, GraphQLContext $context): Idea
    {
        $viewer = $this->viewer($context);

        return DB::transaction(function () use ($args, $viewer): Idea {
            $idea = Idea::query()->lockForUpdate()->findOrFail($args['id']);

            if (isset($args['todoId'])) {
                $this->linkTodo($idea, $args['todoId'], $viewer);
            }

            if (array_key_exists('implementedRef', $args)) {
                $ref = trim((string) $args['implementedRef']);
                $idea->implemented_ref = $ref === '' ? null : $ref;
            }

            if ($idea->implemented_ref === null && ! $idea->todos()->exists()) {
                throw ValidationException::withMessages(['implementedRef' => __('ideas.implemented_with_required')]);
            }

            if (isset($args['implementedAt'])) {
                $idea->implemented_at = $args['implementedAt'];
            }

            if ($idea->status !== IdeaState::ADOPTED) {
                $idea->status = IdeaState::ADOPTED;
                $idea->discard_reason = null;
                $idea->discarded_at = null;
                $idea->discarded_by_user_id = null;
            }

            $idea->adopted_at ??= now();
            $idea->archived_at ??= now();
            $fields = array_keys($idea->getDirty());
            $idea->save();
            IdeaChangeLog::record($idea, $viewer, isset($args['todoId']) ? [...$fields, 'todos'] : $fields);

            return $idea;
        });
    }

    private function saveArchive(Idea $idea, ?Carbon $at, GraphQLContext $context): Idea
    {
        $idea->archived_at = $at;
        $fields = array_keys($idea->getDirty());
        $idea->save();
        IdeaChangeLog::record($idea, $this->viewer($context), $fields);

        return $idea;
    }

    /**
     * The todo belongs to the idea from now on. Only a todo the person may change, and none that came from another idea:
     * that link would be lost. Like the import it is no change of the plan.
     *
     * @throws ValidationException
     */
    private function linkTodo(Idea $idea, int|string $todoId, User $viewer): void
    {
        $todo = Todo::query()->lockForUpdate()->find($todoId);

        if ($todo === null || ! Gate::forUser($viewer)->allows('update', $todo)) {
            throw ValidationException::withMessages(['todoId' => __('ideas.todo_unknown')]);
        }

        if ($todo->idea_id !== null && (int) $todo->idea_id !== (int) $idea->getKey()) {
            throw ValidationException::withMessages(['todoId' => __('ideas.todo_of_other_idea')]);
        }

        Todo::query()->whereKey($todo->getKey())->update(['idea_id' => $idea->getKey()]);
    }

    /**
     * @param  array{id: int|string}  $args
     */
    public function delete(mixed $root, array $args): Idea
    {
        /** @var Idea $idea */
        $idea = $this->deletion->delete(Idea::query()->findOrFail($args['id']));

        return $idea;
    }

    /**
     * A proposal with a draft is made only when the draft would go in (dry run as the recipient).
     *
     * @throws ValidationException
     */
    private function assertDraft(Idea $idea, IdeaKind $kind, ?Project $project, User $recipient): void
    {
        if ($idea->draft === null) {
            return;
        }

        $problems = $this->proposals->problems($idea->draft, $idea->title, $kind, $project, $recipient);

        if ($problems !== []) {
            throw ValidationException::withMessages(['input.draft' => $problems]);
        }
    }

    /**
     * «Shown to the project» needs a project; without one it is off.
     *
     * @throws ValidationException
     */
    private function sharedFlag(int|string|null $projectId, mixed $wanted): bool
    {
        if (! (bool) $wanted) {
            return false;
        }

        if ($projectId === null) {
            throw ValidationException::withMessages(['input.visibleToProject' => __('ideas.visible_needs_project')]);
        }

        return true;
    }

    /**
     * @throws ValidationException
     */
    private function projectId(mixed $viewer, int|string|null $projectId): int|string|null
    {
        if ($projectId === null) {
            return null;
        }

        if (! Project::query()->visibleTo($viewer)->whereKey($projectId)->exists()) {
            throw ValidationException::withMessages(['input.projectId' => __('ideas.project_unknown')]);
        }

        return $projectId;
    }
}
