<?php

namespace App\Core\Search;

use Illuminate\Contracts\Auth\Authenticatable;

/**
 * A kind of thing the search finds by reference. The app registers one per kind (tag "search.kinds"); the core
 * knows no model. The kind decides who may see what: what the person may not see is simply missing, so "does not
 * exist" and "no access" look the same.
 */
interface SearchKind
{
    /** The prefix letter in lower case, for example "k". */
    public function prefix(): string;

    /**
     * Hits for these ids, with the rights of the viewer. At most one query, and no query per row.
     *
     * @param  list<int>  $ids
     * @return array<int, SearchHit> keyed by id; ids the person may not see are left out
     */
    public function hits(Authenticatable $viewer, array $ids): array;
}
