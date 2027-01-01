<?php

namespace App\GraphQL\Queries;

use App\GraphQL\Concerns\ResolvesViewer;
use App\Models\Idea;
use App\Models\Project;
use Illuminate\Database\Eloquent\Builder;
use Nuwave\Lighthouse\Support\Contracts\GraphQLContext;

/**
 * Query.ideaFilterOptions (Auftrag 90): the projects in which the viewer has ideas they may read, with the count, and
 * the count of ideas without a project. One grouped query: no N+1, and no empty filter.
 *
 * The counts follow the chosen status filter of the list (status, forMe, archived), so a project pill counts what the list shows
 * once it is chosen (Auftrag 121 D1, C1).
 */
class IdeaFilterOptions
{
    use ResolvesViewer;

    /**
     * @param  array{status?: string|null, forMe?: bool|null, archived?: bool|null}  $args
     * @return array{projects: list<array{project: Project, count: int}>, withoutProjectCount: int}
     */
    public function __invoke(mixed $root, array $args, GraphQLContext $context): array
    {
        $viewer = $this->viewer($context);
        $counts = Idea::query()
            ->visibleTo($viewer)
            ->archived((bool) ($args['archived'] ?? false))
            ->when($args['status'] ?? null, fn (Builder $query, string $status) => $query->where('status', $status))
            ->when($args['forMe'] ?? false, fn (Builder $query) => $query->where('addressed_to_user_id', $viewer->getKey()))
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
