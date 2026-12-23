<?php

namespace App\GraphQL\Mutations;

use App\Models\Task;
use App\Support\CommitValue;
use Illuminate\Support\Facades\DB;

/**
 * Adds or removes one commit of a task (Auftrag 48), with the right to edit the task (@can update). The rules of the
 * task check the whole list when it is saved (ReleaseRules, TaskObserver).
 */
class TaskCommits
{
    /**
     * @param  array{id: int|string, sha: string}  $args
     */
    public function add(mixed $root, array $args): Task
    {
        return $this->change($args['id'], fn (Task $task) => $task->addCommit((string) CommitValue::normalize($args['sha'])));
    }

    /**
     * @param  array{id: int|string, sha: string}  $args
     */
    public function remove(mixed $root, array $args): Task
    {
        return $this->change($args['id'], fn (Task $task) => $task->removeCommit((string) CommitValue::normalize($args['sha'])));
    }

    private function change(int|string $id, callable $change): Task
    {
        return DB::transaction(function () use ($id, $change): Task {
            $task = Task::query()->with('commitRows')->findOrFail($id);
            $change($task);
            $task->save();

            return $task->load('commitRows');
        });
    }
}
