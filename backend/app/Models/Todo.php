<?php

namespace App\Models;

use App\Casts\RichTextCast;
use App\Core\Activity\ActivityField;
use App\Core\Activity\ActivityObserver;
use App\Core\Activity\Recordable;
use App\Enums\ItemStatus;
use App\Models\Concerns\DerivesProject;
use App\Models\Concerns\RecordsCreator;
use App\Models\Concerns\VisibleToViewer;
use App\Models\Contracts\BelongsToProject;
use App\Observers\TodoObserver;
use Database\Factories\TodoFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Status is computed by the status observer, never set from input.
 */
#[Fillable(['milestone_id', 'title', 'description', 'icon', 'due_date', 'position'])]
#[ObservedBy([TodoObserver::class, ActivityObserver::class])]
class Todo extends Model implements BelongsToProject, Recordable
{
    /** @use HasFactory<TodoFactory> */
    use DerivesProject, HasFactory, RecordsCreator, SoftDeletes, VisibleToViewer;

    /**
     * Same default as the database.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'status' => 'open',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'description' => RichTextCast::class,
            'status' => ItemStatus::class,
            'due_date' => 'date',
            'position' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Milestone, $this>
     */
    public function milestone(): BelongsTo
    {
        return $this->belongsTo(Milestone::class)->withTrashed();
    }

    /**
     * @return BelongsTo<Project, $this>
     */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class)->withTrashed();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * The idea this todo was made from, if any (docs/auftrag-m6.md §2.3).
     *
     * @return BelongsTo<Idea, $this>
     */
    public function idea(): BelongsTo
    {
        return $this->belongsTo(Idea::class)->withTrashed();
    }

    /**
     * @return HasMany<Task, $this>
     */
    public function tasks(): HasMany
    {
        return $this->hasMany(Task::class)->orderBy('position')->orderBy('id');
    }

    public function owningProject(): Project
    {
        return $this->project;
    }

    public function rightsScope(): Project
    {
        return $this->owningProject();
    }

    protected function parentProjectId(): int|string
    {
        return Milestone::query()->whereKey($this->milestone_id)->value('project_id');
    }

    protected static function projectPath(): ?string
    {
        return 'project';
    }

    public static function activityType(): string
    {
        return 'todo';
    }

    /**
     * @return array<string, ActivityField>
     */
    public static function activityFields(): array
    {
        return [
            'title' => ActivityField::VALUE,
            'description' => ActivityField::TEXT,
            'icon' => ActivityField::VALUE,
            'due_date' => ActivityField::VALUE,
            'milestone_id' => ActivityField::PARENT,
            'position' => ActivityField::PLACE,
        ];
    }

    public function activityLabel(): string
    {
        return (string) $this->title;
    }

    public function activityProjectId(): int
    {
        return (int) $this->project_id;
    }
}
