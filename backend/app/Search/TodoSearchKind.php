<?php

namespace App\Search;

use App\Models\Todo;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use stdClass;

final class TodoSearchKind extends ItemSearchKind
{
    public function prefix(): string
    {
        return 't';
    }

    protected function kind(): string
    {
        return 'todo';
    }

    protected function query(User $viewer, array $ids): Builder
    {
        return Todo::withTrashed()->visibleTo($viewer)
            ->join('milestones', 'milestones.id', '=', 'todos.milestone_id')
            ->join('projects', 'projects.id', '=', 'todos.project_id')
            ->whereIn('todos.id', $ids)
            ->select('todos.id', 'todos.title', 'todos.status', 'todos.deleted_at', 'todos.project_id', 'projects.archived_at', 'projects.name as project_name', 'milestones.title as milestone_title');
    }

    protected function context(stdClass $row): string
    {
        return $row->project_name.' › '.$row->milestone_title;
    }
}
