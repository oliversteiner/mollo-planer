<?php

namespace App\Services;

use App\Enums\TaskStatus;
use App\Models\Task;
use Closure;
use Illuminate\Database\Eloquent\Builder;

/**
 * Order of tasks within the Kanban columns of a project.
 *
 * A column is "all tasks of one project with one status". Positions start
 * at 0 and have no gaps after a move or a deletion (tasks in the trash count
 * nowhere).
 *
 * Call inside a transaction: changes lock the project row, so two moves
 * or new tasks in the same project run one after the other. Read nothing in
 * that transaction before the lock: MariaDB (repeatable read) fixes what a
 * transaction sees at its first plain read, so a move that waited for the lock
 * would otherwise still see the board from before it.
 */
class KanbanOrdering
{
    /** The column that holds the place of a task in its Kanban column. */
    public const COLUMN = 'board_position';

    public function __construct(private readonly Ordering $ordering) {}

    /**
     * Position for a new task at the end of a column.
     */
    public function nextPosition(int|string $projectId, TaskStatus $status): int
    {
        return $this->ordering->nextPosition($projectId, $this->column($projectId, $status), self::COLUMN);
    }

    /**
     * Move a task to a column and position. Positions beyond the end place
     * the task last.
     */
    public function move(Task $task, TaskStatus $status, int $position): Task
    {
        return $this->place($task, $status, fn (): int => $position);
    }

    /**
     * Move a task to a column, directly after or before a neighbour that stands there. What lies between the two on the
     * board but is hidden on the page (filter, scope, not loaded) keeps its order.
     *
     * The neighbour is looked up under the lock. One that is not in the column (moved, deleted, of another project, or
     * the task itself) counts as missing: the task then goes to the first place of its own todo in the column, or to the
     * first place of the column when its todo has no task there. The todo of the task never changes.
     */
    public function moveBeside(Task $task, TaskStatus $status, int|string $neighbourId, bool $after): Task
    {
        return $this->place($task, $status, function () use ($task, $status, $neighbourId, $after): int {
            $others = $this->column($task->project_id, $status)
                ->whereKeyNot($task->getKey())
                ->orderBy(self::COLUMN)
                ->orderBy('id')
                ->toBase()
                ->get(['id', 'todo_id']);

            $neighbour = $others->search(fn (object $row): bool => (string) $row->id === (string) $neighbourId);

            if ($neighbour !== false) {
                return $after ? $neighbour + 1 : $neighbour;
            }

            $firstOfTodo = $others->search(fn (object $row): bool => (int) $row->todo_id === (int) $task->todo_id);

            return $firstOfTodo === false ? 0 : $firstOfTodo;
        });
    }

    /**
     * Locks the project, then asks for the place: whatever decides it is read after other moves are done.
     *
     * @param  Closure(): int  $position
     */
    private function place(Task $task, TaskStatus $status, Closure $position): Task
    {
        $projectId = $task->project_id;
        $this->ordering->lockProject($projectId);
        // Read the status again: another move may have changed it before the lock.
        $task->refresh();
        $oldStatus = $task->status;
        $place = $position();

        $task->status = $status;

        $this->ordering->move(
            $task,
            $projectId,
            $this->column($projectId, $status),
            $place,
            $oldStatus !== $status ? $this->column($projectId, $oldStatus) : null,
            self::COLUMN,
        );

        return $task;
    }

    /**
     * Renumbers the given columns from 0, for example after tasks went to
     * the trash. Without statuses: every column of the project.
     */
    public function close(int|string $projectId, TaskStatus ...$statuses): void
    {
        foreach ($statuses === [] ? TaskStatus::cases() : $statuses as $status) {
            $this->ordering->close($projectId, $this->column($projectId, $status), self::COLUMN);
        }
    }

    /**
     * Puts tasks back from the trash at the end of their columns, in their
     * old order. Written quietly: the restore counts as one change.
     *
     * @param  iterable<Task>  $tasks
     */
    public function append(int|string $projectId, iterable $tasks): void
    {
        $byStatus = collect($tasks)->sortBy([['board_position', 'asc'], ['id', 'asc']])->groupBy(fn (Task $task) => $task->status->value);

        foreach ($byStatus as $status => $group) {
            $ids = $group->pluck('id')->all();
            $next = $this->ordering->nextPosition($projectId, $this->column($projectId, TaskStatus::from($status))->whereKeyNot($ids), self::COLUMN);

            foreach ($group as $task) {
                $task->board_position = $next++;
                $task->saveQuietly();
            }
        }
    }

    /**
     * @return Builder<Task>
     */
    private function column(int|string $projectId, TaskStatus $status): Builder
    {
        return Task::query()->inProject($projectId)->where('status', $status->value);
    }
}
