<?php

namespace App\Services;

use App\Enums\Right;
use App\Models\Comment;
use App\Models\Idea;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use App\Policies\UserPolicy;
use App\Support\ProjectHolders;
use App\Support\Rights;
use Illuminate\Support\Arr;

/**
 * The rules for deleting an account, for the server console (app:user-delete). They are the ones of the mutation
 * deleteUser (UserPolicy::delete and the validator KeepsProjectHolders) minus "not yourself", because nobody acts here:
 * the last person with users.manage or roles.manage stays, and no project loses its last member who may delete it.
 * An agent account goes another way, so it is refused here.
 */
class UserDeletion
{
    /**
     * The reason why the account must not be deleted, in words; null if it may.
     */
    public function refusal(User $user): ?string
    {
        if ($user->isAgent()) {
            return __('console.user_delete.agent');
        }

        foreach (UserPolicy::PROTECTED_RIGHTS as $right) {
            if (Rights::allows($user, $right) && Rights::countUsersWith($right, $user) === 0) {
                return __('roles.last_holder', ['right' => $right->label()]);
            }
        }

        $projects = array_map(fn (Project $project): string => $project->name, ProjectHolders::onlyHeldBy($user, null));

        if ($projects !== []) {
            return __('projects.only_holder', [
                'name' => $user->name,
                'projects' => Arr::join($projects, ', ', __('projects.list_and')),
                'right' => Right::PROJECT_DELETE->label(),
            ]);
        }

        return null;
    }

    /**
     * What goes with the account, to show before it is deleted.
     *
     * @return array{projects: int, comments: int, ideas: int, tasks: int}
     */
    public function contentOf(User $user): array
    {
        return [
            'projects' => $user->projects()->count(),
            'comments' => Comment::query()->where('user_id', $user->getKey())->count(),
            'ideas' => Idea::query()->where('user_id', $user->getKey())->count(),
            'tasks' => Task::query()->where('assigned_user_id', $user->getKey())->count(),
        ];
    }

    /**
     * Deletes the account like deleteUser does (database cascades and nulls; the observer removes the avatar and the
     * tokens). The caller has asked refusal() before.
     */
    public function delete(User $user): void
    {
        $user->delete();
    }
}
