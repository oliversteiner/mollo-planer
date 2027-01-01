<?php

namespace App\Services;

use App\Enums\IdeaKind;
use App\Enums\IdeaState;
use App\Enums\Right;
use App\Models\Idea;
use App\Models\Project;
use App\Models\Template;
use App\Models\User;
use App\Planer\Import;
use App\Planer\ImportMode;
use App\Planer\ImportResult;
use App\Support\Rights;
use Illuminate\Validation\ValidationException;

/**
 * Ideas as proposals (Auftrag 83): an author, usually an agent, addresses an idea to a person, who adopts or discards
 * it. Agents create no projects; this is their way to propose one.
 *
 * The draft is always checked and adopted in the name of the person it is for: that person becomes owner of a new
 * project, and an agent could not create one. Adopting is an import (Import::run with the idea), so the assistant's
 * way (importPlan with ideaId) and adoptIdea do the same and run in one transaction.
 */
class IdeaProposals
{
    /** Open proposals one author may have at once. */
    public const OPEN_LIMIT = 10;

    public const REASON_MAX = 500;

    public function __construct(private readonly ProjectLabels $labels) {}

    /**
     * The person a proposal may be for: an approved, active person (no agent account), not the author, with
     * projects.create (kind project) or planer.import in the idea's project (kind plan).
     *
     * @throws ValidationException
     */
    public function recipient(User $author, string $email, ?IdeaKind $kind, ?Project $project): User
    {
        if ($kind === null) {
            throw ValidationException::withMessages(['input.kind' => __('ideas.proposal.kind_required')]);
        }

        $recipient = User::query()->whereRaw('LOWER(email) = ?', [mb_strtolower(trim($email))])->first();

        if ($recipient === null || $recipient->approved_at === null || $recipient->isDeactivated()) {
            throw ValidationException::withMessages(['input.addressedToEmail' => __('ideas.proposal.recipient_unknown', ['email' => $email])]);
        }

        if ($recipient->isAgent()) {
            throw ValidationException::withMessages(['input.addressedToEmail' => __('ideas.proposal.recipient_agent', ['name' => $recipient->name])]);
        }

        if ((int) $recipient->getKey() === (int) $author->getKey()) {
            throw ValidationException::withMessages(['input.addressedToEmail' => __('ideas.proposal.recipient_self')]);
        }

        if ($kind === IdeaKind::PLAN && $project === null) {
            throw ValidationException::withMessages(['input.projectId' => __('ideas.proposal.project_required')]);
        }

        $allowed = $kind === IdeaKind::PROJECT
            ? Rights::allows($recipient, Right::PROJECTS_CREATE)
            : Rights::allows($recipient, Right::PLANER_IMPORT, $project);

        if (! $allowed) {
            throw ValidationException::withMessages(['input.addressedToEmail' => __('ideas.proposal.recipient_right_'.$kind->value, ['name' => $recipient->name, 'project' => (string) $project?->name])]);
        }

        return $recipient;
    }

    /**
     * @throws ValidationException When the author has OPEN_LIMIT open proposals already
     */
    public function assertRoom(User $author): void
    {
        $open = Idea::query()
            ->where('user_id', $author->getKey())
            ->whereNotNull('addressed_to_user_id')
            ->where('status', IdeaState::OPEN->value)
            ->count();

        if ($open >= self::OPEN_LIMIT) {
            throw ValidationException::withMessages(['input.addressedToEmail' => __('ideas.proposal.limit', ['limit' => self::OPEN_LIMIT])]);
        }
    }

    /**
     * Dry run of the draft as the recipient would adopt it. The messages of what would fail, empty when it would work.
     * A person of the draft who is gone or no member counts as a problem here, not as a warning: a proposal is taken as
     * it is, nobody would notice an assignment left out (Auftrag 83 B).
     *
     * @return list<string>
     */
    public function problems(?string $draft, string $title, IdeaKind $kind, ?Project $project, User $recipient): array
    {
        $project = $kind === IdeaKind::PLAN ? $project : null;
        $problems = $this->preconditions($draft, $kind === IdeaKind::PLAN, $project);

        if ($problems !== []) {
            return $problems;
        }

        $result = $this->strict($this->run((string) $draft, $title, $project, $recipient, null, null, true));

        return array_map(fn (array $error): string => $error['message'], $result->errors);
    }

    /**
     * Whether the draft of an open proposal would still go in, checked fresh (people may have left, the project may be
     * archived). Kept on the model for the rest of the request: isDraftValid and draftProblems ask both.
     *
     * @return list<string>|null null when the idea is no open proposal
     */
    public function check(Idea $idea): ?array
    {
        if (! $idea->isProposal() || ! $idea->isOpen() || $idea->kind === null) {
            return null;
        }

        $recipient = $idea->addressedTo;

        if ($recipient === null) {
            return [__('ideas.proposal.recipient_gone')];
        }

        return $idea->draftCheck ??= $this->problems($idea->draft, $idea->title, $idea->kind, $idea->project, $recipient);
    }

    /**
     * Adopt a proposal (the policy has said the actor may): import its draft as the actor, who becomes owner of a new
     * project, or into the idea's project. A proposal for a new project goes into the existing project $into instead
     * when the actor chose one (Auftrag 121 I-1); for a plan, $into must be the idea's project. A new project
     * gets the labels of $template when the draft has none of its own (Auftrag 147); otherwise a warning says that the
     * template has no effect. On any error nothing is written and the idea stays open.
     */
    public function adopt(Idea $idea, User $actor, ?string $projectName, bool $dryRun, ?Project $into = null, ?Template $template = null): ImportResult
    {
        $kind = $idea->kind ?? IdeaKind::PROJECT;
        $project = $kind === IdeaKind::PLAN ? ($into ?? $idea->project) : $into;
        $adds = $kind === IdeaKind::PLAN || $into !== null;
        $problems = $kind === IdeaKind::PLAN && $into !== null && (int) $into->getKey() !== (int) $idea->project_id
            ? [__('planer.import.idea_target_plan', ['project' => (string) $idea->project?->name])]
            : $this->preconditions($idea->draft, $adds, $project);

        if (! $adds && ! Rights::allows($actor, Right::PROJECTS_CREATE)) {
            $problems[] = __('ideas.proposal.recipient_right_project', ['name' => $actor->name, 'project' => '']);
        }

        if ($adds && $problems === [] && ! Rights::allows($actor, Right::PLANER_IMPORT, $project)) {
            $problems[] = __('ideas.proposal.recipient_right_plan', ['name' => $actor->name, 'project' => $project->name]);
        }

        if ($problems !== []) {
            return new ImportResult(errors: array_map(fn (string $message): array => ['path' => '', 'kind' => 'idea', 'message' => $message], $problems), dryRun: $dryRun);
        }

        // Asked before the import: adopting writes the document with its labels back into the draft.
        $unused = $template !== null && $this->hasLabels(json_decode((string) $idea->draft, true, 512, JSON_THROW_ON_ERROR)) ? $template : null;

        // First the dry run, strict about people; only when it is clean, the import itself.
        $preview = $this->strict($this->run((string) $idea->draft, $idea->title, $project, $actor, $idea, $projectName, true, $template));

        if ($dryRun || ! $preview->ok()) {
            return $this->withUnusedTemplate($preview, $unused);
        }

        return $this->withUnusedTemplate($this->run((string) $idea->draft, $idea->title, $project, $actor, $idea, $projectName, false, $template), $unused);
    }

    public function discard(Idea $idea, User $actor, ?string $reason): Idea
    {
        $reason = trim((string) $reason);

        $idea->status = IdeaState::DISCARDED;
        $idea->discard_reason = $reason === '' ? null : $reason;
        $idea->discarded_at = now();
        $idea->discarded_by_user_id = $actor->getKey();
        $idea->save();

        return $idea;
    }

    /** Open proposals addressed to the person; archived ones no longer wait for an answer. */
    public static function openFor(User $user): int
    {
        return Idea::query()->archived(false)->where('addressed_to_user_id', $user->getKey())->where('status', IdeaState::OPEN->value)->count();
    }

    /**
     * What keeps a draft from going in before any import: there is none, or its project is gone or archived.
     *
     * @return list<string>
     */
    private function preconditions(?string $draft, bool $adds, ?Project $project): array
    {
        if ($draft === null) {
            return [__('ideas.proposal.no_draft')];
        }

        if ($adds && ($project === null || $project->trashed())) {
            return [__('ideas.proposal.project_gone')];
        }

        if ($adds && $project->isArchived()) {
            return [__('ideas.proposal.project_archived', ['project' => $project->name])];
        }

        return [];
    }

    /** Warnings (a person left out) become errors. */
    private function strict(ImportResult $result): ImportResult
    {
        if ($result->warnings === []) {
            return $result;
        }

        $errors = [...$result->errors, ...array_map(fn (array $warning): array => ['path' => $warning['path'], 'kind' => 'person', 'message' => $warning['message']], $result->warnings)];

        return new ImportResult(changes: $result->changes, errors: $errors, dryRun: true, projectId: null);
    }

    /** The draft has labels of its own, so the chosen template does nothing: a warning after strict(), no error. */
    private function withUnusedTemplate(ImportResult $result, ?Template $unused): ImportResult
    {
        return $unused === null ? $result : $result->withWarning('project.labels', __('ideas.proposal.template_unused', ['template' => $unused->name]));
    }

    /** @param  array<string, mixed>  $document */
    private function hasLabels(array $document): bool
    {
        return ($document['project']['labels'] ?? []) !== [];
    }

    /**
     * Import the draft: as a new project when $project is null, else as an addition to $project (append only). $template
     * gives a new project its labels when the draft has none.
     */
    private function run(string $draft, string $title, ?Project $project, User $actor, ?Idea $idea, ?string $projectName, bool $dryRun, ?Template $template = null): ImportResult
    {
        $document = json_decode($draft, true, 512, JSON_THROW_ON_ERROR);

        // A new project needs a name and a language: the idea's title and the language of the person who owns it,
        // unless the draft has them; the name chosen at adopting wins.
        if ($project === null) {
            $document['project'] = is_array($document['project'] ?? null) ? $document['project'] : [];
            $name = trim((string) $projectName);
            $document['project']['name'] = $name !== '' ? $name : ($document['project']['name'] ?? $title);
            $document['project']['locale'] ??= $actor->accountLocale();

            if ($template !== null && ! $this->hasLabels($document)) {
                $document['project']['labels'] = $this->labels->documentLabels($template, (string) $document['project']['locale']);
            }
        } else {
            // An addition changes nothing of the project itself; the draft names it only because the format asks so.
            unset($document['project']);
        }

        return app(Import::class)->run(
            $project,
            $document,
            ImportMode::Partial,
            $dryRun,
            false,
            $actor,
            $project !== null,
            null,
            $idea,
        );
    }
}
