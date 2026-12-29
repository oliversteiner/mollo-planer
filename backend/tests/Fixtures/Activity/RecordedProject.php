<?php

namespace Tests\Fixtures\Activity;

use App\Core\Activity\ActivityField;
use App\Core\Activity\ActivityObserver;
use App\Core\Activity\Recordable;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/** A recorded model of its own on the table of the projects: the log of the base is tested without the models of the app. */
#[ObservedBy(ActivityObserver::class)]
class RecordedProject extends Model implements Recordable
{
    use SoftDeletes;

    protected $table = 'projects';

    protected $guarded = [];

    protected $casts = ['archived_at' => 'date'];

    public static function activityType(): string
    {
        return 'recorded_project';
    }

    public static function activityFields(): array
    {
        return [
            'name' => ActivityField::VALUE,
            'description' => ActivityField::TEXT,
            'deleted_by' => ActivityField::USER,
            'archived_at' => ActivityField::VALUE,
        ];
    }

    public function activityLabel(): ?string
    {
        return $this->getAttribute('name');
    }

    public function activityProjectId(): ?int
    {
        return $this->getKey();
    }
}
