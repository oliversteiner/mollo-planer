<?php

namespace App\Search;

use App\Core\Search\SearchHit;
use App\Core\Search\SearchKind;
use App\Enums\Right;
use App\Models\Project;
use App\Support\Rights;
use Illuminate\Contracts\Auth\Authenticatable;

/** A deleted project shows only to those who may bring it back (as in Query.trash without a project). */
final class ProjectSearchKind implements SearchKind
{
    public function prefix(): string
    {
        return 'p';
    }

    public function hits(Authenticatable $viewer, array $ids): array
    {
        $viewer = SearchViewer::of($viewer);

        $hits = [];

        foreach (Project::withTrashed()->visibleTo($viewer)->whereIn('id', $ids)->get() as $project) {
            $trashed = $project->trashed();

            if ($trashed && ! Rights::allows($viewer, Right::TRASH_RESTORE, $project)) {
                continue;
            }

            $hits[(int) $project->id] = new SearchHit('project', (int) $project->id, 'p-'.$project->id, (string) $project->name, '', (int) $project->id, null, $trashed, $project->isArchived());
        }

        return $hits;
    }
}
