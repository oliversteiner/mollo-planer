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

    /**
     * "M19" without a project: the 19th milestone of every project the viewer may see, counted as in one project
     * (position, then id, deleted ones left out). Cut to EVERYWHERE_LIMIT hits for one number, lowest project id first.
     */
    public function hitsByNumberEverywhere(Authenticatable $viewer, array $numbers): array
    {
        $viewer = SearchViewer::of($viewer);

        if ($numbers === []) {
            return [];
        }

        $numbered = Milestone::query()
            ->join('projects', 'projects.id', '=', 'milestones.project_id')
            ->whereIn('milestones.project_id', Project::query()->visibleTo($viewer)->select('projects.id'))
            ->selectRaw('milestones.id, milestones.title, milestones.status, milestones.project_id, projects.name as project_name, projects.archived_at, ROW_NUMBER() OVER (PARTITION BY milestones.project_id ORDER BY milestones.position, milestones.id) as number');

        $rows = Milestone::query()->withoutGlobalScopes()->fromSub($numbered, 'numbered')
            ->whereIn('number', $numbers)
            ->orderBy('project_id')
            ->get(['id', 'title', 'status', 'project_id', 'project_name', 'archived_at', 'number']);

        $hits = [];

        foreach ($rows as $row) {
            $number = (int) $row->getAttribute('number');

            if (count($hits[$number] ?? []) >= self::EVERYWHERE_LIMIT) {
                continue;
            }

            $hits[$number][] = new SearchHit('milestone', (int) $row->getAttribute('id'), 'm-'.$row->getAttribute('id'), (string) $row->getAttribute('title'), (string) $row->getAttribute('project_name'), (int) $row->getAttribute('project_id'), $row->status->value, false, $row->getAttribute('archived_at') !== null);
        }

        return $hits;
    }
}
