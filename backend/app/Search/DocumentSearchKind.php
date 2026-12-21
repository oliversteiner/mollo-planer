<?php

namespace App\Search;

use App\Core\Search\SearchHit;
use App\Core\Search\SearchKind;
use App\Enums\DocumentAccess;
use App\Models\Document;
use App\Services\DocumentAccessService;
use Illuminate\Contracts\Auth\Authenticatable;

/** Documents follow DocumentAccessService (READ or more; in the trash only MANAGE), the same rule as every list. */
final class DocumentSearchKind implements SearchKind
{
    public function __construct(private readonly DocumentAccessService $access) {}

    public function prefix(): string
    {
        return 'd';
    }

    public function hits(Authenticatable $viewer, array $ids): array
    {
        $viewer = SearchViewer::of($viewer);

        $documents = Document::withTrashed()->with('project')->whereIn('id', $ids)->get();
        $this->access->preload($viewer, $documents);

        $hits = [];

        foreach ($documents as $document) {
            if (! $this->access->levelOf($viewer, $document)->atLeast(DocumentAccess::READ)) {
                continue;
            }

            $project = $document->project;
            $hits[(int) $document->id] = new SearchHit('document', (int) $document->id, 'd-'.$document->id, (string) $document->title, (string) $project?->name, (int) $document->project_id, null, $document->trashed(), (bool) $project?->isArchived());
        }

        return $hits;
    }
}
