<?php

namespace App\Search;

use App\Core\Search\SearchesByNumber;
use App\Core\Search\SearchHit;
use App\Models\Milestone;
use App\Models\Project;
use App\Models\User;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Builder;
use stdClass;

final class MilestoneSearchKind extends ItemSearchKind implements SearchesByNumber
{
    public function prefix(): string
    {
        return 'm';
    }

    protected function kind(): string
    {
        return 'milestone';
    }

    protected function query(User $viewer, array $ids): Builder
    {
        return Milestone::withTrashed()->visibleTo($viewer)
            ->join('projects', 'projects.id', '=', 'milestones.project_id')
            ->whereIn('milestones.id', $ids)
            ->select('milestones.id', 'milestones.title', 'milestones.status', 'milestones.deleted_at', 'milestones.project_id', 'projects.archived_at', 'projects.name as project_name');
    }

    protected function context(stdClass $row): string
    {
        return (string) $row->project_name;
    }

    /**
     * "M13": the milestone in the 13th place of the project, as the page shows it (position, then id). The
     * project must be one the viewer may see; deleted milestones have no number.
     */
    public function hitsByNumber(Authenticatable $viewer, int $projectId, array $numbers): array
    {
        $viewer = SearchViewer::of($viewer);

        $project = Project::query()->visibleTo($viewer)->find($projectId);

        if ($project === null) {
            return [];
        }

        $milestones = Milestone::query()->where('project_id', $project->getKey())->orderBy('position')->orderBy('id')
            ->get(['id', 'title', 'status', 'project_id'])->values();

        $hits = [];

        foreach ($numbers as $number) {
            $milestone = $milestones->get($number - 1);

            if ($milestone !== null) {
                $hits[$number] = new SearchHit('milestone', (int) $milestone->id, 'm-'.$milestone->id, (string) $milestone->title, (string) $project->name, (int) $project->getKey(), (string) $milestone->status->value, false, $project->isArchived());
            }
        }

        return $hits;
    }
}
