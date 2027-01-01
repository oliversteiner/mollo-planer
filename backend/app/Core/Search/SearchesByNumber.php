<?php

namespace App\Core\Search;

use Illuminate\Contracts\Auth\Authenticatable;

/** A kind that is also found by its number in a project (the milestone, "M13"). */
interface SearchesByNumber extends SearchKind
{
    /**
     * @param  list<int>  $numbers
     * @return array<int, SearchHit> keyed by number; empty when the person may not see the project
     */
    public function hitsByNumber(Authenticatable $viewer, int $projectId, array $numbers): array;

    /** The most hits one number gives without a project; more projects than that are cut. */
    public const int EVERYWHERE_LIMIT = 20;

    /**
     * The same number in every project the person may see ("M19" without a project).
     *
     * @param  list<int>  $numbers
     * @return array<int, list<SearchHit>> keyed by number, at most EVERYWHERE_LIMIT hits each
     */
    public function hitsByNumberEverywhere(Authenticatable $viewer, array $numbers): array;
}
