<?php

namespace App\Services;

use App\Core\Rights\AreaDirectory;
use App\Core\Rights\RightsScope;
use App\Models\Project;
use InvalidArgumentException;

/**
 * The areas of the planner are its projects (Auftrag 126, K3a).
 */
class ProjectAreaDirectory implements AreaDirectory
{
    public function find(int|string $id): ?RightsScope
    {
        return Project::query()->find($id);
    }

    public function memberIds(RightsScope $area): array
    {
        if (! $area instanceof Project) {
            throw new InvalidArgumentException('The area is not a project.');
        }

        return array_values($area->members()->pluck('users.id')->map(fn ($id): int => (int) $id)->all());
    }
}
