<?php

namespace App\Services;

use App\Models\Project;
use App\Models\ProjectFolder;
use App\Models\ProjectFolderItem;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The folders of one person (Auftrag 117). Every change locks the row of the person first: the limit, the unique names and
 * the order are then checked against what is really there. Projects are never touched.
 */
class ProjectFolders
{
    /** @return Collection<int, ProjectFolder> */
    public function of(User $user): Collection
    {
        return ProjectFolder::query()->where('user_id', $user->getKey())->orderBy('position')->orderBy('id')->get();
    }

    /**
     * A new folder at the end, with a project in it if one is given (all or nothing).
     *
     * @throws ValidationException
     */
    public function create(User $user, string $name, ?string $icon, ?Project $project): ProjectFolder
    {
        return $this->locked($user, function () use ($user, $name, $icon, $project): ProjectFolder {
            $folders = $this->of($user);
            $name = self::clean($name, 'name');
            $this->assertRoom($folders->count() + 1, 'name');

            if ($folders->contains(fn (ProjectFolder $folder): bool => self::same($folder->name, $name))) {
                throw ValidationException::withMessages(['name' => __('folders.name_taken')]);
            }

            $folder = $this->add($user, $name, $icon, (int) $folders->max('position') + 1);

            if ($project !== null) {
                $this->put($user, $project, $folder);
            }

            return $folder;
        });
    }

    /**
     * Names, icons, order, new folders and deletions in one step. The order is the one of the list. A folder that is
     * neither in the list nor to be deleted (made meanwhile in another window) stays, at the end.
     *
     * @param  list<array{id?: int|string|null, name: string, icon?: string|null}>  $rows
     * @param  list<int|string>  $deleteIds
     * @return Collection<int, ProjectFolder>
     *
     * @throws ValidationException
     */
    public function save(User $user, array $rows, array $deleteIds): Collection
    {
        return $this->locked($user, function () use ($user, $rows, $deleteIds): Collection {
            $left = $this->of($user)->keyBy(fn (ProjectFolder $folder): string => (string) $folder->getKey());

            foreach (array_unique(array_map(strval(...), $deleteIds)) as $id) {
                // Gone already: that is what was wanted.
                $left->pull($id)?->delete();
            }

            $names = [];
            $position = 0;

            foreach ($rows as $index => $row) {
                $name = self::clean($row['name'], "folders.{$index}.name");
                $this->assertFree($names, $name, "folders.{$index}.name");
                $names[] = $name;
                $position++;

                if (! isset($row['id'])) {
                    $this->add($user, $name, $row['icon'] ?? null, $position);

                    continue;
                }

                $folder = $left->pull((string) $row['id'])
                    ?? throw ValidationException::withMessages(["folders.{$index}.id" => __('folders.unknown')]);
                $folder->fill(['name' => $name, 'icon' => $row['icon'] ?? null, 'position' => $position])->save();
            }

            foreach ($left as $folder) {
                $index = array_find_key($names, fn (string $name): bool => self::same($name, $folder->name));

                if ($index !== null) {
                    throw ValidationException::withMessages(["folders.{$index}.name" => __('folders.name_taken')]);
                }

                $folder->position = ++$position;
                $folder->save();
            }

            $this->assertRoom($position, 'folders');

            return $this->of($user);
        });
    }

    /** Deletes a folder; its projects stay, without one. Null: it is gone already. */
    public function delete(User $user, int|string $id): ?ProjectFolder
    {
        return $this->locked($user, function () use ($user, $id): ?ProjectFolder {
            $folder = ProjectFolder::query()->where('user_id', $user->getKey())->find($id);
            $folder?->delete();

            return $folder;
        });
    }

    /**
     * Puts a project into a folder, or (null) into none.
     *
     * @throws ValidationException
     */
    public function assign(User $user, Project $project, int|string|null $folderId): void
    {
        $this->locked($user, function () use ($user, $project, $folderId): void {
            if ($folderId === null) {
                self::forget($user, $project);

                return;
            }

            $folder = ProjectFolder::query()->where('user_id', $user->getKey())->find($folderId)
                ?? throw ValidationException::withMessages(['folderId' => __('folders.unknown')]);
            $this->put($user, $project, $folder);
        });
    }

    /** The person left the project: its place in their folders goes too. */
    public static function forget(User $user, Project $project): void
    {
        ProjectFolderItem::query()->where('user_id', $user->getKey())->where('project_id', $project->getKey())->delete();
    }

    private function put(User $user, Project $project, ProjectFolder $folder): void
    {
        ProjectFolderItem::query()->updateOrCreate(
            ['user_id' => $user->getKey(), 'project_id' => $project->getKey()],
            ['project_folder_id' => $folder->getKey()],
        );
    }

    private function add(User $user, string $name, ?string $icon, int $position): ProjectFolder
    {
        $folder = new ProjectFolder(['name' => $name, 'icon' => $icon, 'position' => $position]);
        $folder->user()->associate($user);
        $folder->save();

        return $folder;
    }

    /** @throws ValidationException */
    private function assertRoom(int $count, string $field): void
    {
        if ($count > ProjectFolder::LIMIT) {
            throw ValidationException::withMessages([$field => __('folders.limit', ['max' => ProjectFolder::LIMIT])]);
        }
    }

    /**
     * @param  list<string>  $names
     *
     * @throws ValidationException
     */
    private function assertFree(array $names, string $name, string $field): void
    {
        if (array_any($names, fn (string $other): bool => self::same($other, $name))) {
            throw ValidationException::withMessages([$field => __('folders.name_taken')]);
        }
    }

    /** @throws ValidationException */
    private static function clean(string $name, string $field): string
    {
        $name = trim($name);
        $length = mb_strlen($name);

        if ($length < 2 || $length > 60) {
            throw ValidationException::withMessages([$field => __('folders.name_length')]);
        }

        return $name;
    }

    private static function same(string $a, string $b): bool
    {
        return mb_strtolower($a) === mb_strtolower($b);
    }

    /**
     * @template T
     *
     * @param  \Closure(): T  $change
     * @return T
     */
    private function locked(User $user, \Closure $change): mixed
    {
        return DB::transaction(function () use ($user, $change): mixed {
            User::query()->whereKey($user->getKey())->lockForUpdate()->first(['id']);

            return $change();
        });
    }
}
