<?php

namespace App\Search;

use App\Enums\Right;
use App\Models\Project;
use App\Models\User;
use App\Support\Rights;

/**
 * Who may see deleted things in the search: the people who see the trash of the project (trash.restore or
 * trash.purge there, as in Query.trash). The projects load once, and only when a hit is in the trash.
 */
final class TrashVisibility
{
    /** @var array<int, Project|null> */
    private array $projects = [];

    /**
     * @param  iterable<int>  $projectIds
     */
    public function load(iterable $projectIds): void
    {
        $missing = collect($projectIds)->unique()->reject(fn (int $id): bool => array_key_exists($id, $this->projects))->values()->all();

        if ($missing === []) {
            return;
        }

        $found = Project::withTrashed()->whereIn('id', $missing)->get()->keyBy('id');

        foreach ($missing as $id) {
            $this->projects[$id] = $found->get($id);
        }
    }

    public function mayView(User $viewer, int $projectId): bool
    {
        $this->load([$projectId]);
        $project = $this->projects[$projectId] ?? null;

        return $project !== null && (Rights::allows($viewer, Right::TRASH_RESTORE, $project) || Rights::allows($viewer, Right::TRASH_PURGE, $project));
    }
}
