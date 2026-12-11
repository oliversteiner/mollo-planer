<?php

namespace App\GraphQL\Queries;

use App\GraphQL\Concerns\ResolvesViewer;
use App\Models\Idea;
use App\Models\Project;
use Nuwave\Lighthouse\Support\Contracts\GraphQLContext;

/**
 * Query.ideaFilterOptions (Auftrag 90): the projects in which the viewer has ideas they may read, with the count, and
 * the count of ideas without a project. One grouped query: no N+1, and no empty filter.
 */
class IdeaFilterOptions
{
    use ResolvesViewer;

    /**
     * @return array{projects: list<array{project: Project, count: int}>, withoutProjectCount: int}
     */
    public function __invoke(mixed $root, array $args, GraphQLContext $context): array
    {
        $counts = Idea::query()
            ->visibleTo($this->viewer($context))
            ->selectRaw('project_id, count(*) as aggregate')
            ->groupBy('project_id')
            ->pluck('aggregate', 'project_id');

        $projects = Project::query()->whereIn('id', $counts->keys()->filter()->all())->orderBy('name')->get();

        return [
            'projects' => $projects->map(fn (Project $project): array => ['project' => $project, 'count' => (int) $counts[$project->getKey()]])->all(),
            'withoutProjectCount' => (int) ($counts[''] ?? $counts[null] ?? 0),
        ];
    }
}
