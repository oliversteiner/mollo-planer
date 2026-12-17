<?php

namespace App\Services;

use App\Enums\ReleaseStatus;
use App\Enums\TaskStatus;
use App\Models\Milestone;
use App\Models\Task;
use App\Models\TaskCommit;
use App\Support\CommitValue;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Rules of releases and commits (spec/format-v2.md, §5.3). Checked whenever a
 * milestone or a task is saved, so every way in (GraphQL, import, MCP, seeders)
 * keeps them. Derived statuses are written quietly and do not pass here.
 */
final class ReleaseRules
{
    private const VERSION = '/^\d+\.\d+$/';

    /** How many task titles a message names. */
    private const LISTED = 5;

    private static bool $suspended = false;

    /**
     * Runs the work without the checks at each save. The import checks the
     * result as a whole: a milestone may be released before its last task
     * is written.
     *
     * @template T
     *
     * @param  callable(): T  $work
     * @return T
     */
    public static function withoutChecks(callable $work): mixed
    {
        $before = self::$suspended;
        self::$suspended = true;

        try {
            return $work();
        } finally {
            self::$suspended = $before;
        }
    }

    /**
     * The date of the release follows the status (task 29): a milestone that becomes released without a date gets
     * today's, a milestone that is not released has none (going back to planned clears it). An import keeps what the
     * file says (the date is optional there, the validator hints at a missing one).
     */
    public static function applyReleaseDate(Milestone $milestone): void
    {
        if (self::$suspended) {
            return;
        }

        if ($milestone->getAttribute('release_status') === ReleaseStatus::RELEASED) {
            if ($milestone->release_date === null && (! $milestone->exists || $milestone->isDirty('release_status'))) {
                $milestone->release_date = now()->startOfDay();
            }

            return;
        }

        // A date given together with another status is an error (checkMilestone); one that is left over is cleared.
        if ($milestone->release_date !== null && ! $milestone->isDirty('release_date')) {
            $milestone->release_date = null;
        }
    }

    /**
     * @throws ValidationException
     */
    public static function checkMilestone(Milestone $milestone, bool $always = false): void
    {
        if (self::$suspended && ! $always) {
            return;
        }

        $errors = [];
        $version = $milestone->release_version;
        $status = $milestone->release_status;

        if (($version === null) !== ($status === null)) {
            $errors['input.releaseStatus'] = __('release.pair');
        }

        if ($milestone->getAttribute('release_date') !== null && $milestone->getAttribute('release_status') !== ReleaseStatus::RELEASED) {
            $errors['input.releaseDate'] = __('release.date_only_released');
        }

        if ($version !== null && preg_match(self::VERSION, $version) !== 1) {
            $errors['input.releaseVersion'] = __('release.version_format');
        }

        if ($status === ReleaseStatus::RELEASED && $milestone->exists) {
            $messages = self::releaseBlockers($milestone);

            if ($messages !== []) {
                $errors['input.releaseStatus'] = $messages;
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    /**
     * Why the milestone cannot be released, one message per reason, each
     * naming the tasks (docs/fix-m1-abnahme.md F3.8).
     *
     * @return list<string>
     */
    private static function releaseBlockers(Milestone $milestone): array
    {
        $tasks = Task::query()
            ->join('todos', 'todos.id', '=', 'tasks.todo_id')
            ->where('todos.milestone_id', $milestone->getKey())
            ->orderBy('todos.position')
            ->orderBy('tasks.id')
            ->with('commitRows')
            ->get(['tasks.id', 'tasks.title', 'tasks.status', 'tasks.without_commit']);

        $messages = [];

        $open = $tasks->filter(fn (Task $task): bool => $task->status !== TaskStatus::DONE)
            ->map(fn (Task $task): string => in_array($task->status, [TaskStatus::IDEA, TaskStatus::PLANNED], true)
                ? $task->title.' ('.__('release.status.'.$task->status->value).')'
                : $task->title);
        if ($open->isNotEmpty()) {
            $messages[] = __('release.not_done', ['tasks' => self::listOf($open->values()->all())]);
        }

        $withoutCommit = $tasks->filter(fn (Task $task): bool => $task->status === TaskStatus::DONE && ! $task->hasCommitOrNone())
            ->map(fn (Task $task): string => $task->title);
        if ($withoutCommit->isNotEmpty()) {
            $messages[] = __('release.commit_missing_tasks', ['tasks' => self::listOf($withoutCommit->values()->all())]);
        }

        return $messages;
    }

    /**
     * At most five titles, then "and 3 more".
     *
     * @param  list<string>  $titles
     */
    private static function listOf(array $titles): string
    {
        $shown = implode(', ', array_slice($titles, 0, self::LISTED));
        $more = count($titles) - self::LISTED;

        return $more > 0 ? __('release.and_more', ['list' => $shown, 'count' => $more]) : $shown;
    }

    /**
     * @throws ValidationException
     */
    public static function checkTask(Task $task, bool $always = false, ?string $milestoneStatus = null): void
    {
        if (self::$suspended && ! $always) {
            return;
        }

        $errors = [];
        $hashes = $task->commitHashes();

        if (in_array('none', $hashes, true)) {
            $errors['input.commit'] = __('release.none_with_commits');
        } elseif (self::newInvalidHashes($task, $hashes) !== []) {
            $errors['input.commit'] = __('release.commit_format');
        }

        if ($task->without_commit && $task->status !== TaskStatus::DONE) {
            $errors['input.commit'] = __('release.none_only_done');
        }

        // The caller of a long list reads the status of the milestones together and passes it in.
        $milestoneStatus ??= DB::table('todos')
            ->join('milestones', 'milestones.id', '=', 'todos.milestone_id')
            ->where('todos.id', $task->todo_id)
            ->value('milestones.release_status');

        if ($milestoneStatus === ReleaseStatus::RELEASED->value) {
            if ($task->status !== TaskStatus::DONE) {
                $errors['status'] = __('release.task_not_done');
            } elseif (! $task->hasCommitOrNone()) {
                $errors['input.commit'] = __('release.commit_missing');
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    /**
     * The entries that are no hash and not stored yet. An old value (written when letters up to z were allowed) stays
     * and does not block a change of status or title: only new or changed entries are checked. The stored list is read
     * only when there is something to doubt, so a long import costs no query per task.
     *
     * @param  list<string>  $hashes
     * @return list<string>
     */
    private static function newInvalidHashes(Task $task, array $hashes): array
    {
        $invalid = array_values(array_filter($hashes, fn (string $hash): bool => ! CommitValue::isHash($hash)));

        if ($invalid === [] || ! $task->exists) {
            return $invalid;
        }

        $stored = TaskCommit::query()->where('task_id', $task->getKey())->pluck('sha')->all();

        return array_values(array_diff($invalid, $stored));
    }
}
