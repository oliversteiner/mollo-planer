<?php

namespace App\Models;

use App\Casts\RichTextCast;
use App\Core\Activity\ActivityField;
use App\Core\Activity\ActivityObserver;
use App\Core\Activity\Recordable;
use App\Enums\TaskStatus;
use App\Models\Concerns\DerivesProject;
use App\Models\Concerns\RecordsCreator;
use App\Models\Concerns\VisibleToViewer;
use App\Models\Contracts\BelongsToProject;
use App\Observers\TaskObserver;
use App\Support\CommitValue;
use Database\Factories\TaskFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Auth;

/**
 * Status and Kanban position are changed by moveTask, the assignee by assignTask.
 */
#[Fillable(['todo_id', 'title', 'description', 'icon', 'due_date', 'user_story', 'commit'])]
#[ObservedBy([TaskObserver::class, ActivityObserver::class])]
class Task extends Model implements BelongsToProject, Recordable
{
    /** @use HasFactory<TaskFactory> */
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
            'status' => TaskStatus::class,
            'due_date' => 'date',
            'done_at' => 'datetime',
            'board_position' => 'integer',
            'position' => 'integer',
            'user_story' => 'array',
            'without_commit' => 'boolean',
        ];
    }

    /**
     * Hashes set but not yet written to task_commits; null = the stored list holds (Auftrag 48).
     *
     * @var list<string>|null
     */
    private ?array $pendingCommits = null;

    /**
     * The old single field, kept for GraphQL and forms (Auftrag 48): reads `none`, the hashes as «a, b» or null; a
     * written value replaces the whole list («a, b» is split, «None» and capitals are normalised, Auftrag 87). The
     * column of the same name is no longer read or written.
     *
     * @return Attribute<string|null, string|null>
     */
    protected function commit(): Attribute
    {
        return Attribute::make(
            get: function (): ?string {
                $entries = $this->commitEntries();

                return $entries === [] ? null : implode(', ', $entries);
            },
            set: function (?string $value): array {
                $this->setCommitList(CommitValue::list($value));

                return ['without_commit' => $this->attributes['without_commit'] ?? false];
            },
        );
    }

    /**
     * The commits, in their order. Read them through commitHashes(), which knows the ones not yet saved.
     *
     * @return HasMany<TaskCommit, $this>
     */
    public function commitRows(): HasMany
    {
        return $this->hasMany(TaskCommit::class)->orderBy('position')->orderBy('id');
    }

    /**
     * The hashes of the task, also the ones set but not yet saved.
     *
     * @return list<string>
     */
    public function commitHashes(): array
    {
        if ($this->pendingCommits !== null) {
            return $this->pendingCommits;
        }

        if (! $this->exists) {
            return [];
        }

        $rows = $this->relationLoaded('commitRows') ? $this->commitRows : $this->commitRows()->get(['sha']);

        return array_values($rows->pluck('sha')->all());
    }

    /**
     * The commits as the plan file and the tools write them: ['none'] for a task on purpose without a commit, else the
     * hashes (maybe none).
     *
     * @return list<string>
     */
    public function commitEntries(): array
    {
        $hashes = $this->commitHashes();

        return $this->without_commit && $hashes === [] ? ['none'] : $hashes;
    }

    /** At least one commit, or `none`: what a done task in a released version needs. */
    public function hasCommitOrNone(): bool
    {
        return $this->without_commit || $this->commitHashes() !== [];
    }

    /**
     * Replaces the list. `none` (alone) marks the task as done without a commit; with hashes next to it, the rules of the
     * task refuse it on save. The list is written when the task is saved (TaskObserver).
     *
     * @param  list<string>  $entries  normalised (CommitValue::list)
     */
    public function setCommitList(array $entries): void
    {
        $none = in_array('none', $entries, true);
        $hashes = array_values(array_filter($entries, fn (string $entry): bool => $entry !== 'none'));

        $this->attributes['without_commit'] = $none;
        $this->pendingCommits = $none && $hashes === [] ? [] : ($none ? [...$hashes, 'none'] : $hashes);
    }

    /** Adds one hash at the end; one that is there already (also as the longer or shorter form of the same hash) changes nothing. */
    public function addCommit(string $sha): void
    {
        $hashes = $this->commitHashes();

        if (array_filter($hashes, fn (string $hash): bool => CommitValue::sameCommit($hash, $sha)) === []) {
            $this->setCommitList([...$hashes, $sha]);
        }
    }

    /** Removes one hash; an unknown one changes nothing. */
    public function removeCommit(string $sha): void
    {
        $this->setCommitList(array_values(array_filter($this->commitEntries(), fn (string $entry): bool => $entry !== $sha)));
    }

    /** A list set but not yet written: a save is needed even when no column changed. */
    public function hasPendingCommits(): bool
    {
        return $this->pendingCommits !== null;
    }

    /**
     * The list waiting to be written, or null (TaskObserver takes it once).
     *
     * @return list<string>|null
     */
    public function takePendingCommits(): ?array
    {
        $pending = $this->pendingCommits;
        $this->pendingCommits = null;

        return $pending;
    }

    /**
     * @return BelongsTo<Todo, $this>
     */
    public function todo(): BelongsTo
    {
        return $this->belongsTo(Todo::class)->withTrashed();
    }

    /**
     * Labels of the task, in the order of their set.
     *
     * @return BelongsToMany<Label, $this>
     */
    public function labels(): BelongsToMany
    {
        return $this->belongsToMany(Label::class)->orderBy('labels.position')->orderBy('labels.id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_user_id');
    }

    /**
     * Comments, oldest first.
     *
     * @return HasMany<Comment, $this>
     */
    public function comments(): HasMany
    {
        return $this->hasMany(Comment::class)->oldest('id');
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
        return Todo::query()->whereKey($this->todo_id)->value('project_id');
    }

    /**
     * All tasks of a project (through todo and milestone).
     *
     * @param  Builder<static>  $query
     */
    public function scopeInProject(Builder $query, int|string $projectId): void
    {
        $query->where('project_id', $projectId);
    }

    /**
     * Only tasks assigned to the logged-in user (myTasks). Combine with
     * visibleToViewer so tasks in projects the user left stay hidden.
     *
     * @param  Builder<static>  $query
     */
    public function scopeAssignedToViewer(Builder $query): void
    {
        $user = Auth::user();

        $this->scopeAssignedTo($query, $user instanceof User ? $user : null);
    }

    /**
     * Only tasks assigned to the given user. Guests get none.
     *
     * @param  Builder<static>  $query
     */
    public function scopeAssignedTo(Builder $query, ?User $user): void
    {
        if ($user === null) {
            $query->whereRaw('1 = 0');

            return;
        }

        $query->where('assigned_user_id', $user->getKey());
    }

    protected static function projectPath(): ?string
    {
        return 'project';
    }

    public static function activityType(): string
    {
        return 'task';
    }

    /**
     * @return array<string, ActivityField>
     */
    public static function activityFields(): array
    {
        return [
            'title' => ActivityField::VALUE,
            'description' => ActivityField::TEXT,
            'user_story' => ActivityField::TEXT,
            'icon' => ActivityField::VALUE,
            'due_date' => ActivityField::VALUE,
            'status' => ActivityField::VALUE,
            'commits' => ActivityField::VALUE,
            'labels' => ActivityField::VALUE,
            'assigned_user_id' => ActivityField::USER,
            'todo_id' => ActivityField::PARENT,
            'position' => ActivityField::PLACE,
            'board_position' => ActivityField::PLACE,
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
