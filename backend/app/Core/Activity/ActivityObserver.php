<?php

namespace App\Core\Activity;

use Illuminate\Database\Eloquent\Model;

/**
 * Writes the changes of a Recordable model into the activity log; the model names it in #[ObservedBy]. Changes written
 * quietly (a derived status) or with a query (the order of siblings) have no event and leave no entry.
 *
 * A new element is recorded without its values: the entry of the first change holds the old ones.
 */
final readonly class ActivityObserver
{
    public function __construct(private Activity $activity) {}

    public function created(Model&Recordable $model): void
    {
        $this->activity->record($model, ActivityAction::CREATED);
    }

    public function updated(Model&Recordable $model): void
    {
        $this->activity->recordUpdate($model);
    }

    /** Before the row goes: when a project is deleted for good, its entry could not refer to it afterwards. */
    public function deleting(Model&Recordable $model): void
    {
        $forGood = method_exists($model, 'isForceDeleting') && $model->isForceDeleting();

        $this->activity->record($model, $forGood ? ActivityAction::PURGED : ActivityAction::DELETED);
    }

    public function restored(Model&Recordable $model): void
    {
        $this->activity->record($model, ActivityAction::RESTORED);
    }
}
