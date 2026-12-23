<?php

namespace App\Search;

use App\Core\Search\SearchHit;
use App\Core\Search\SearchKind;
use App\Models\User;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Builder;
use stdClass;

/**
 * The part the kinds of a project share: one query with joins (no query per row), the rights from the scope
 * visibleToViewer of the model, and the trash rule. Rows in the trash only for those who see the trash.
 */
abstract class ItemSearchKind implements SearchKind
{
    public function __construct(protected readonly TrashVisibility $trash) {}

    /** The query for the ids, with the rights of the viewer, trashed rows included. Columns: see row(). */
    abstract protected function query(User $viewer, array $ids): Builder;

    /** The kind name in the hit ("task", "todo" ...). */
    abstract protected function kind(): string;

    /** The text under the title: where the thing lives. */
    abstract protected function context(stdClass $row): string;

    public function hits(Authenticatable $viewer, array $ids): array
    {
        $viewer = SearchViewer::of($viewer);

        $rows = $this->query($viewer, $ids)->toBase()->get();

        $deleted = $rows->filter(fn (stdClass $row): bool => $row->deleted_at !== null);
        $this->trash->load($deleted->pluck('project_id')->map(fn ($id): int => (int) $id));

        $hits = [];

        foreach ($rows as $row) {
            $trashed = $row->deleted_at !== null;

            if ($trashed && ! $this->trash->mayView($viewer, (int) $row->project_id)) {
                continue;
            }

            $hits[(int) $row->id] = new SearchHit(
                kind: $this->kind(),
                id: (int) $row->id,
                ref: $this->prefix().'-'.$row->id,
                title: (string) $row->title,
                context: $this->context($row),
                projectId: (int) $row->project_id,
                status: $row->status !== null ? (string) $row->status : null,
                trashed: $trashed,
                archived: $row->archived_at !== null,
            );
        }

        return $hits;
    }
}
