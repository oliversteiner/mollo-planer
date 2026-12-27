<?php

namespace App\GraphQL\Mutations;

use App\Enums\TaskStatus;
use App\GraphQL\Concerns\ResolvesViewer;
use App\Models\Task;
use App\Services\KanbanOrdering;
use App\Services\Ordering;
use App\Services\TaskNotifier;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Nuwave\Lighthouse\Support\Contracts\GraphQLContext;

/**
 * Moves a task in the Kanban. Leaving IDEA for another status sends the
 * assignment mail (planer-abgleich §8.2, Nr. 5), if the task has an assignee.
 */
class MoveTask
{
    use ResolvesViewer;

    public function __construct(
        private readonly KanbanOrdering $ordering,
        private readonly Ordering $projects,
        private readonly TaskNotifier $notifier,
    ) {}

    /**
     * The place in the column: an absolute position (pages from before the board shows only a part), or a visible
     * neighbour. Exactly one of the three.
     *
     * @param  array{id: int|string, status: string, position?: int|null, afterTaskId?: int|string|null, beforeTaskId?: int|string|null}  $args
     */
    public function __invoke(mixed $root, array $args, GraphQLContext $context): Task
    {
        $viewer = $this->viewer($context);
        $position = $args['position'] ?? null;
        $after = $args['afterTaskId'] ?? null;
        $before = $args['beforeTaskId'] ?? null;

        if (count(array_filter([$position, $after, $before], fn (mixed $value): bool => $value !== null)) !== 1) {
            throw ValidationException::withMessages(['position' => 'Give exactly one of position, afterTaskId and beforeTaskId.']);
        }

        // Outside the transaction: its first statement has to be the lock (KanbanOrdering).
        $task = Task::findOrFail($args['id']);

        return DB::transaction(function () use ($args, $viewer, $task, $position, $after, $before): Task {
            $this->projects->lockProject($task->project_id);
            $wasIdea = $task->refresh()->status === TaskStatus::IDEA;
            $status = TaskStatus::from($args['status']);

            $moved = $position !== null
                ? $this->ordering->move($task, $status, $position)
                : $this->ordering->moveBeside($task, $status, $after ?? $before, after: $after !== null);

            if ($wasIdea && $moved->status !== TaskStatus::IDEA && $moved->assigned_user_id !== null) {
                $this->notifier->assigned($moved, $viewer);
            }

            return $moved;
        });
    }
}
