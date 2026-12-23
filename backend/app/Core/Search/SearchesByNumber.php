<?php

namespace App\Core\Search;

use Illuminate\Contracts\Auth\Authenticatable;

/** A kind that is also found by its number inside a project (the milestone, "M13"). */
interface SearchesByNumber extends SearchKind
{
    /**
     * @param  list<int>  $numbers
     * @return array<int, SearchHit> keyed by number; empty when the person may not see the project
     */
    public function hitsByNumber(Authenticatable $viewer, int $projectId, array $numbers): array;
}
