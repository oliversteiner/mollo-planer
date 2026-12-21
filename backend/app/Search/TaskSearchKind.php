<?php

namespace App\Search;

use App\Models\Task;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use stdClass;

final class TaskSearchKind extends ItemSearchKind
{
    public function prefix(): string
    {
        return 'k';
    }

    protected function kind(): string
    {
        return 'task';
    }

    protected function query(User $viewer, array $ids): Builder
    {
        return Task::withTrashed()->visibleTo($viewer)
            ->join('todos', 'todos.id', '=', 'tasks.todo_id')
            ->join('milestones', 'milestones.id', '=', 'todos.milestone_id')
            ->join('projects', 'projects.id', '=', 'tasks.project_id')
            ->whereIn('tasks.id', $ids)
            ->select('tasks.id', 'tasks.title', 'tasks.status', 'tasks.deleted_at', 'tasks.project_id', 'projects.archived_at', 'projects.name as project_name', 'milestones.title as milestone_title', 'todos.title as todo_title');
    }

    protected function context(stdClass $row): string
    {
        return $row->project_name.' › '.$row->milestone_title.' › '.$row->todo_title;
    }
}
