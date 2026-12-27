<?php

namespace App\Services;

use App\Core\Accounts\AccountHoldings;
use App\Enums\Right;
use App\Models\Comment;
use App\Models\Idea;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use App\Support\ProjectHolders;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;

/**
 * What the planner holds for an account: no project loses its last member who may delete it; projects, comments,
 * ideas and assigned tasks are counted before the account goes.
 */
class PlannerAccountHoldings implements AccountHoldings
{
    public function refusal(Model $account): ?string
    {
        assert($account instanceof User);

        $projects = array_map(fn (Project $project): string => $project->name, ProjectHolders::onlyHeldBy($account, null));

        if ($projects === []) {
            return null;
        }

        return __('projects.only_holder', [
            'name' => $account->name,
            'projects' => Arr::join($projects, ', ', __('projects.list_and')),
            'right' => Right::PROJECT_DELETE->label(),
        ]);
    }

    /**
     * @return array{projects: int, comments: int, ideas: int, tasks: int}
     */
    public function counts(Model $account): array
    {
        assert($account instanceof User);

        return [
            'projects' => $account->projects()->count(),
            'comments' => Comment::query()->where('user_id', $account->getKey())->count(),
            'ideas' => Idea::query()->where('user_id', $account->getKey())->count(),
            'tasks' => Task::query()->where('assigned_user_id', $account->getKey())->count(),
        ];
    }
}
