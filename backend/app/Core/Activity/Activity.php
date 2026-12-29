<?php

namespace App\Core\Activity;

use BackedEnum;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * Writes the activity log: who changed what, when and through which entrance (docs/protokoll.md). The entry is written at
 * once with the connection of the change, so it shares its transaction: a dry run or a rollback leaves nothing behind.
 */
final class Activity
{
    /** A longer value is only noted as changed; long texts belong to ActivityField::TEXT anyway. */
    private const MAX_VALUE_LENGTH = 300;

    public function __construct(private readonly ActivityContext $context, private readonly ActivityTypes $types) {}

    /**
     * @param  array<string, array{mixed, mixed}>  $changes  field => [old, new]; fields that are not registered are dropped
     */
    public function record((Model&Recordable)|ActivitySubject $subject, ActivityAction $action, array $changes = []): void
    {
        $about = $subject instanceof ActivitySubject ? $subject : ActivitySubject::of($subject);
        $changes = $this->visible($about->type, $changes);
        $origin = $this->context->origin();
        $actor = $this->context->actor();

        ActivityEntry::query()->create([
            'actor_id' => $actor->id,
            'actor_kind' => $actor->kind,
            'channel' => $origin->channel,
            'access' => self::cut($origin->access, 80),
            'batch_id' => $origin->batchId,
            'project_id' => $about->projectId,
            'subject_type' => $about->type,
            'subject_id' => $about->id,
            'subject_label' => self::cut($about->label, 200),
            'action' => $action,
            'changes' => $changes === [] ? null : $changes,
        ]);
    }

    /**
     * The changes of a model that was just saved, one entry per action (ActivityField::action()): a title and a new
     * parent saved together are an update and a move. Nothing to see in the log (only other fields changed): no entry.
     */
    public function recordUpdate(Model&Recordable $model): void
    {
        $changes = [];

        foreach (array_intersect_key($this->types->fieldsOf($model::activityType()), $model->getChanges()) as $field => $kind) {
            $action = $kind->action();

            if ($action === null) {
                continue;
            }

            $isDate = $model->hasCast($field, ['date', 'immutable_date']);
            $changes[$action->value][$field] = array_map(
                fn (mixed $value): mixed => $isDate && $value instanceof DateTimeInterface ? $value->format('Y-m-d') : $value,
                [$model->getOriginal($field), $model->getAttribute($field)],
            );
        }

        foreach ($changes as $action => $fields) {
            $this->record($model, ActivityAction::from($action), $fields);
        }
    }

    /**
     * @param  array<string, array{mixed, mixed}>  $changes
     * @return array<string, true|array{mixed, mixed}>
     */
    private function visible(string $type, array $changes): array
    {
        $visible = [];

        foreach (array_intersect_key($this->types->fieldsOf($type), $changes) as $field => $kind) {
            $values = array_map(self::readable(...), $changes[$field]);

            $visible[$field] = match ($kind) {
                ActivityField::TEXT => true,
                ActivityField::USER => array_map(fn (mixed $id): ?array => $id === null ? null : ['user' => (int) $id], $values),
                ActivityField::VALUE, ActivityField::PARENT, ActivityField::PLACE => array_all($values, self::isShort(...)) ? $values : true,
            };
        }

        return $visible;
    }

    /** The key of an enum, an ISO date. */
    private static function readable(mixed $value): mixed
    {
        return match (true) {
            $value instanceof BackedEnum => $value->value,
            $value instanceof DateTimeInterface => $value->format(DATE_ATOM),
            default => $value,
        };
    }

    private static function isShort(mixed $value): bool
    {
        return $value === null || (is_scalar($value) && mb_strlen((string) $value) <= self::MAX_VALUE_LENGTH);
    }

    private static function cut(?string $text, int $length): ?string
    {
        return $text === null ? null : Str::limit($text, $length - 1, '…');
    }
}
