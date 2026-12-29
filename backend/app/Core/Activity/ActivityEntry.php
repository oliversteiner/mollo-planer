<?php

namespace App\Core\Activity;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseEloquentBuilder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One line of the activity log. Append-only: ActivityEntryBuilder refuses changes. Written only by Activity.
 *
 * @property int $id
 * @property Carbon $created_at
 * @property int|null $actor_id null: nobody signed in, or with the kind user or agent a deleted account
 * @property ActorKind $actor_kind
 * @property ActivityChannel $channel
 * @property string|null $access
 * @property string|null $batch_id
 * @property int|null $project_id
 * @property string $subject_type
 * @property int|null $subject_id
 * @property string|null $subject_label
 * @property ActivityAction $action
 * @property array<string, true|array{mixed, mixed}>|null $changes
 */
#[Fillable(['actor_id', 'actor_kind', 'channel', 'access', 'batch_id', 'project_id', 'subject_type', 'subject_id', 'subject_label', 'action', 'changes'])]
#[UseEloquentBuilder(ActivityEntryBuilder::class)]
class ActivityEntry extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'activity_log';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'actor_kind' => ActorKind::class,
            'channel' => ActivityChannel::class,
            'action' => ActivityAction::class,
            'changes' => 'json:unicode',
        ];
    }
}
