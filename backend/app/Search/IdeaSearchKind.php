<?php

namespace App\Search;

use App\Core\Search\SearchHit;
use App\Core\Search\SearchKind;
use App\Models\Idea;
use Illuminate\Contracts\Auth\Authenticatable;

/** Ideas follow Idea::visibleTo. A deleted idea shows only to its owner (the trash of ideas is private). */
final class IdeaSearchKind implements SearchKind
{
    public function prefix(): string
    {
        return 'i';
    }

    public function hits(Authenticatable $viewer, array $ids): array
    {
        $viewer = SearchViewer::of($viewer);

        $rows = Idea::withTrashed()->visibleTo($viewer)
            ->leftJoin('projects', 'projects.id', '=', 'ideas.project_id')
            ->whereIn('ideas.id', $ids)
            ->select('ideas.id', 'ideas.title', 'ideas.status', 'ideas.user_id', 'ideas.deleted_at', 'ideas.project_id', 'projects.archived_at', 'projects.name as project_name')
            ->toBase()->get();

        $hits = [];

        foreach ($rows as $row) {
            $trashed = $row->deleted_at !== null;

            if ($trashed && (int) $row->user_id !== (int) $viewer->getKey()) {
                continue;
            }

            $hits[(int) $row->id] = new SearchHit('idea', (int) $row->id, 'i-'.$row->id, (string) $row->title, (string) ($row->project_name ?? ''), $row->project_id !== null ? (int) $row->project_id : null, (string) $row->status, $trashed, $row->archived_at !== null);
        }

        return $hits;
    }
}
