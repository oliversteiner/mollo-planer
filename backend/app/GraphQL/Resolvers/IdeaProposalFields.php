<?php

namespace App\GraphQL\Resolvers;

use App\Enums\TaskStatus;
use App\GraphQL\Concerns\ResolvesViewer;
use App\Models\Idea;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use App\Services\IdeaProposals;
use App\Support\Rights;
use Nuwave\Lighthouse\Support\Contracts\GraphQLContext;

/**
 * Fields of proposals (Auftrag 83). isDraftValid and draftProblems run the dry run fresh when they are read: a stored
 * answer would go stale when a person leaves or the project is archived, and the list of open proposals is short
 * (at most 10 per author). Only open proposals are checked; the answer is kept on the model for the request.
 */
class IdeaProposalFields
{
    use ResolvesViewer;

    public function __construct(private readonly IdeaProposals $proposals) {}

    public function isDraftValid(Idea $idea): ?bool
    {
        $problems = $this->proposals->check($idea);

        return $problems === null ? null : $problems === [];
    }

    /**
     * @return list<string>
     */
    public function draftProblems(Idea $idea): array
    {
        return $this->proposals->check($idea) ?? [];
    }

    /** Project.openIdeasCount: the open ideas of the project that the viewer reads (Auftrag 90). */
    public function openInProject(Project $project, array $args, GraphQLContext $context): int
    {
        return Idea::query()->visibleTo($this->viewer($context))->archived(false)->where('project_id', $project->getKey())->where('status', 'open')->count();
    }

    /** Project.ideaTasksCount: tasks with the status idea (the viewer sees the project, so the tasks). */
    public function ideaTasks(Project $project): int
    {
        return Task::query()->where('project_id', $project->getKey())->where('status', TaskStatus::IDEA)->count();
    }

    /** The project the proposal went into, when the viewer may see it. */
    public function adoptedProject(Idea $idea, array $args, GraphQLContext $context): ?Project
    {
        $project = $idea->adoptedProject;

        return $project !== null && Rights::canView($this->viewer($context), $project) ? $project : null;
    }

    /** User.openProposalsForMe: only on the viewer's own account. */
    public function openForViewer(User $user, array $args, GraphQLContext $context): ?int
    {
        return (int) $user->getKey() === (int) $this->viewer($context)->getKey() ? IdeaProposals::openFor($user) : null;
    }
}
