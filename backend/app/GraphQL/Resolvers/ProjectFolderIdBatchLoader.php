<?php

namespace App\GraphQL\Resolvers;

use App\Models\ProjectFolderItem;
use GraphQL\Deferred;

/** The folders of all projects of one GraphQL field in one query, for one person. */
final class ProjectFolderIdBatchLoader
{
    /** @var array<int|string, true> */
    private array $pending = [];

    /** @var array<int|string, int|null> */
    private array $results = [];

    public function __construct(private readonly int $userId) {}

    public function load(int|string $key): Deferred
    {
        if (! array_key_exists($key, $this->results)) {
            $this->pending[$key] = true;
        }

        return new Deferred(function () use ($key): ?int {
            if ($this->pending !== []) {
                $keys = array_keys($this->pending);
                $this->pending = [];
                $found = ProjectFolderItem::query()->where('user_id', $this->userId)->whereIn('project_id', $keys)->pluck('project_folder_id', 'project_id');

                foreach ($keys as $id) {
                    $this->results[$id] = isset($found[$id]) ? (int) $found[$id] : null;
                }
            }

            return $this->results[$key] ?? null;
        });
    }
}
