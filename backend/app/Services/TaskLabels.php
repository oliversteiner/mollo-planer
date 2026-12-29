<?php

namespace App\Services;

use App\Core\Activity\Activity;
use App\Core\Activity\ActivityAction;
use App\Models\Label;
use App\Models\Project;
use App\Models\Task;
use App\Planer\PlanerRevision;
use Illuminate\Validation\ValidationException;

/**
 * The only place that writes the labels of a task. Labels come from the
 * labels of its project; one the task has may stay when it was moved to a
 * project without it (it is shown, but cannot be chosen again).
 */
class TaskLabels
{
    public function __construct(private readonly Activity $activity) {}

    /**
     * Checks the ids and gives the task exactly these labels.
     *
     * @param  list<int|string>  $labelIds
     *
     * @throws ValidationException
     */
    public function set(Task $task, array $labelIds, string $field = 'labelIds'): void
    {
        $synced = $task->labels()->sync($this->validated($task->owningProject(), $labelIds, $task, $field));
        $this->record($task, $synced['attached'], $synced['detached']);
        // Pivot changes fire no model events; the labels are in the planer file.
        app(PlanerRevision::class)->touch($task->project_id);
    }

    /**
     * The labels before and after, as keys. The first labels of a new task belong to its creation.
     *
     * @param  array<int, int|string>  $attached
     * @param  array<int, int|string>  $detached
     */
    private function record(Task $task, array $attached, array $detached): void
    {
        if ($task->wasRecentlyCreated || ($attached === [] && $detached === [])) {
            return;
        }

        $now = $task->labels()->pluck('labels.id')->all();
        $labels = Label::query()->whereKey([...$now, ...$detached])->orderBy('position')->orderBy('id')->pluck('key', 'id');

        $this->activity->record($task, ActivityAction::UPDATED, ['labels' => [
            $labels->except($attached)->implode(', ') ?: null,
            $labels->only($now)->implode(', ') ?: null,
        ]]);
    }

    /**
     * Checks the ids and returns them as integers, without duplicates.
     *
     * @param  list<int|string>  $labelIds
     * @return list<int>
     *
     * @throws ValidationException
     */
    private function validated(Project $project, array $labelIds, Task $task, string $field): array
    {
        $ids = array_values(array_unique(array_map('intval', $labelIds)));

        if ($ids === []) {
            return [];
        }

        $allowed = $project->labels()->pluck('labels.id')->merge($task->labels()->pluck('labels.id'));

        $allowed = $allowed->map(fn ($id) => (int) $id)->all();

        foreach ($ids as $id) {
            if (! in_array($id, $allowed, true)) {
                throw ValidationException::withMessages([$field => __('labels.not_in_set')]);
            }
        }

        return $ids;
    }
}
