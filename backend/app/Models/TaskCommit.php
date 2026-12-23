<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One commit of a task (Auftrag 48): a lower-case hash of 7 to 40 characters, in the order of the task's list. Written
 * only by Task (setCommitList and the observer), never on its own: the rules of the task check the whole list.
 */
#[Fillable(['task_id', 'sha', 'position'])]
class TaskCommit extends Model
{
    public const UPDATED_AT = null;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['position' => 'integer'];
    }

    /**
     * @return BelongsTo<Task, $this>
     */
    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class)->withTrashed();
    }
}
