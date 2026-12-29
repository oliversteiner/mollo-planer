<?php

namespace App\Observers;

use App\Core\Activity\Activity;
use App\Core\Activity\ActivityAction;
use App\Enums\TaskStatus;
use App\Models\Task;
use App\Models\TaskCommit;
use App\Observers\Concerns\TouchesPlanerRevision;
use App\Planer\PlanerLimits;
use App\Services\ItemStatusSync;
use App\Services\KanbanOrdering;
use App\Services\Ordering;
use App\Services\ReleaseRules;

/**
 * Lifecycle of a task in one place: the rules of releases and commits, its
 * place in the Kanban column and in its todo, and the todo status, which follows its tasks.
 * A task in the trash counts nowhere; back from the trash it goes to the end
 * of its column. Deleting it for good changes neither order nor planer file.
 */
class TaskObserver
{
    use TouchesPlanerRevision;

    public function __construct(
        private readonly ItemStatusSync $statusSync,
        private readonly KanbanOrdering $kanban,
        private readonly Ordering $ordering,
        private readonly Activity $activity,
    ) {}

    public function creating(Task $task): void
    {
        PlanerLimits::assertTaskRoom($task->todo_id);

        $task->position = $this->ordering->nextPosition($task->project_id, Task::query()->where('todo_id', $task->todo_id));
    }

    public function saving(Task $task): void
    {
        ReleaseRules::checkTask($task);

        // The time a task became done, for the course in the statistics: set once on the way into done, cleared on the way out.
        if (! $task->exists || $task->isDirty('status')) {
            $task->done_at = $task->getAttribute('status') === TaskStatus::DONE ? ($task->done_at ?? now()) : null;
        }
    }

    /**
     * Writes the commits set on the task (Auftrag 48), after the rules have checked them in saving. A changed list counts
     * for the plan even when nothing else of the task changed.
     */
    public function saved(Task $task): void
    {
        $hashes = $task->takePendingCommits();

        if ($hashes === null) {
            return;
        }

        $stored = TaskCommit::query()->where('task_id', $task->getKey())->orderBy('position')->orderBy('id')->pluck('sha')->all();

        if ($stored !== $hashes) {
            TaskCommit::query()->where('task_id', $task->getKey())->whereNotIn('sha', $hashes)->delete();

            foreach ($hashes as $position => $sha) {
                TaskCommit::query()->updateOrCreate(['task_id' => $task->getKey(), 'sha' => $sha], ['position' => $position]);
            }

            $this->touchRevision($task->project_id);
        }

        $task->unsetRelation('commitRows');
        $this->recordCommits($task, $stored, $hashes);
    }

    /**
     * The commits before and after, `none` for a task on purpose without one. Those of a new task belong to its creation.
     *
     * @param  list<string>  $before
     * @param  list<string>  $after
     */
    private function recordCommits(Task $task, array $before, array $after): void
    {
        $text = fn (array $hashes, mixed $none): ?string => $hashes === [] ? ($none ? 'none' : null) : implode(', ', $hashes);
        $changes = [$text($before, $task->getOriginal('without_commit')), $text($after, $task->without_commit)];

        if (! $task->wasRecentlyCreated && $changes[0] !== $changes[1]) {
            $this->activity->record($task, ActivityAction::UPDATED, ['commits' => $changes]);
        }
    }

    public function created(Task $task): void
    {
        $this->touchRevision($task->project_id);

        $this->statusSync->syncTodo($task->todo_id);
    }

    public function updated(Task $task): void
    {
        $this->touchRevision($task->project_id);

        if ($task->wasChanged('todo_id')) {
            $this->statusSync->syncTodo($task->getOriginal('todo_id'));
            $this->statusSync->syncTodo($task->todo_id);

            return;
        }

        if ($task->wasChanged('status')) {
            $this->statusSync->syncTodo($task->todo_id);
        }
    }

    /** Moved to the trash: no gap in its column, the todo status follows. */
    public function deleted(Task $task): void
    {
        if ($task->isForceDeleting()) {
            return;
        }

        $this->kanban->close($task->project_id, $task->status);
        $this->ordering->close($task->project_id, Task::query()->where('todo_id', $task->todo_id));
        $this->touchRevision($task->project_id);

        $this->statusSync->syncTodo($task->todo_id);
    }

    /** Back from the trash: at the end of its column. */
    public function restoring(Task $task): void
    {
        $task->board_position = $this->kanban->nextPosition($task->project_id, $task->status);
        $task->position = $this->ordering->nextPosition($task->project_id, Task::query()->where('todo_id', $task->todo_id));
    }

    public function restored(Task $task): void
    {
        $this->touchRevision($task->project_id);

        $this->statusSync->syncTodo($task->todo_id);
    }

    /** Gone for good, with its comments (cascade). */
    public function forceDeleted(Task $task): void {}
}
