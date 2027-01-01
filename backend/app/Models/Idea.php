<?php

namespace App\Models;

use App\Casts\RichTextCast;
use App\Enums\IdeaKind;
use App\Enums\IdeaState;
use App\Enums\Right;
use App\Support\Rights;
use Database\Factories\IdeaFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * A private idea (docs/auftrag-m6.md §2): title, description, optionally a project and a draft (a planer-v2
 * excerpt). Only its author changes it; with ideas.viewAny others may read it. The author (user_id) comes from
 * the login, never from input.
 *
 * A proposal (Auftrag 83) is an idea addressed to a person (addressed_to_user_id) with a kind: that person adopts it
 * (a new project, or an addition to the idea's project) or discards it. Once adopted or discarded, it no longer changes.
 *
 * The archive (Auftrag 110) is apart from the status: any idea goes there and comes back. An adopted idea goes there by
 * itself; implemented_ref and implemented_at say with what and when it was done outside the planner.
 *
 * @property array<string, mixed>|null $description
 * @property IdeaState $status
 * @property IdeaKind|null $kind
 * @property bool $visible_to_project
 * @property Carbon|null $archived_at
 * @property string|null $implemented_ref
 * @property Carbon|null $implemented_at
 */
#[Fillable(['title', 'description', 'draft'])]
class Idea extends Model
{
    /** @use HasFactory<IdeaFactory> */
    use HasFactory, SoftDeletes;

    /**
     * The fresh check of a proposal's draft, kept for the rest of the request (App\Services\IdeaProposals::check).
     *
     * @var list<string>|null
     */
    public ?array $draftCheck = null;

    /**
     * Same default as the database.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'status' => 'open',
        'visible_to_project' => false,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'description' => RichTextCast::class,
            'status' => IdeaState::class,
            'kind' => IdeaKind::class,
            'visible_to_project' => 'boolean',
            'adopted_at' => 'datetime',
            'discarded_at' => 'datetime',
            'archived_at' => 'datetime',
            'implemented_at' => 'date',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * The person a proposal is addressed to (Auftrag 83), or null for a private idea.
     *
     * @return BelongsTo<User, $this>
     */
    public function addressedTo(): BelongsTo
    {
        return $this->belongsTo(User::class, 'addressed_to_user_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function adoptedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'adopted_by_user_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function discardedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'discarded_by_user_id');
    }

    /**
     * The project a proposal went into when it was adopted.
     *
     * @return BelongsTo<Project, $this>
     */
    public function adoptedProject(): BelongsTo
    {
        return $this->belongsTo(Project::class, 'adopted_project_id');
    }

    /**
     * The ideas a person may read (Auftrag 90): their own, proposals to them, those of the project they are
     * a member of that are shown to the project, and all with ideas.viewAny.
     *
     * @param  Builder<Idea>  $query
     */
    public function scopeVisibleTo(Builder $query, User $viewer): void
    {
        if (Rights::allows($viewer, Right::IDEAS_VIEW_ANY)) {
            return;
        }

        $query->where(fn (Builder $own) => $own
            ->where('ideas.user_id', $viewer->getKey())
            ->orWhere('ideas.addressed_to_user_id', $viewer->getKey())
            ->orWhere(fn (Builder $shared) => $shared
                ->where('ideas.visible_to_project', true)
                ->whereIn('ideas.project_id', $this->memberProjectIds($viewer))));
    }

    /**
     * Archived ideas, or (false) the others.
     *
     * @param  Builder<static>  $query
     */
    public function scopeArchived(Builder $query, bool $archived = true): void
    {
        $archived ? $query->whereNotNull('ideas.archived_at') : $query->whereNull('ideas.archived_at');
    }

    /** @return \Illuminate\Database\Query\Builder */
    private function memberProjectIds(User $viewer)
    {
        return DB::table('project_user')->where('user_id', $viewer->getKey())->select('project_id');
    }

    /** Addressed to a person (Auftrag 83), not a private idea. */
    public function isProposal(): bool
    {
        return $this->addressed_to_user_id !== null;
    }

    public function isOpen(): bool
    {
        return $this->status === IdeaState::OPEN;
    }

    /**
     * @return BelongsTo<Project, $this>
     */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class)->withTrashed();
    }

    /**
     * The todos made from this idea.
     *
     * @return HasMany<Todo, $this>
     */
    public function todos(): HasMany
    {
        return $this->hasMany(Todo::class);
    }
}
