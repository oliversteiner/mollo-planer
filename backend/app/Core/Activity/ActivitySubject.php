<?php

namespace App\Core\Activity;

use Illuminate\Database\Eloquent\Model;

/**
 * What an entry is about when there is no Recordable model for it (a setting, a membership). Its kind and fields are
 * registered in ActivityTypes.
 */
final readonly class ActivitySubject
{
    public function __construct(
        public string $type,
        public ?int $id = null,
        public ?string $label = null,
        public ?int $projectId = null,
    ) {}

    public static function of(Model&Recordable $model): self
    {
        return new self($model::activityType(), $model->getKey() === null ? null : (int) $model->getKey(), $model->activityLabel(), $model->activityProjectId());
    }
}
