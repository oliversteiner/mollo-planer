<?php

namespace App\Models\Concerns;

use App\Enums\Right;
use App\Models\User;
use App\Support\Rights;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;

/**
 * Read filter for an area (App\Core\Rights\RightsScope, here a project) and
 * everything that lives in one.
 *
 * The rule itself (who sees which area) is in App\Support\Rights.
 * This trait only follows the relations up to the area.
 */
trait VisibleToViewer
{
    /**
     * Relation path from this model to its project, for example
     * "todo.milestone.project". Null for the project itself.
     */
    abstract protected static function projectPath(): ?string;

    /**
     * Only what the logged-in user may see. Used by the GraphQL schema
     * (scopes: ["visibleToViewer"]); Lighthouse passes the field
     * arguments, which are not needed here.
     *
     * @param  Builder<static>  $query
     */
    public function scopeVisibleToViewer(Builder $query): void
    {
        $user = Auth::user();

        $this->scopeVisibleTo($query, $user instanceof User ? $user : null);
    }

    /**
     * Only what the given user may see.
     *
     * @param  Builder<static>  $query
     */
    public function scopeVisibleTo(Builder $query, ?User $user): void
    {
        if (Rights::allows($user, Right::PROJECTS_VIEW_ALL)) {
            return;
        }

        $path = static::projectPath();

        if ($path === null) {
            Rights::constrainToVisibleProjects($query, $user);

            return;
        }

        $query->whereHas($path, fn (Builder $projects) => Rights::constrainToVisibleProjects($projects, $user));
    }

    /**
     * Only what lies in projects that are not archived: lists across
     * projects (dashboard, myTasks) leave the archive out.
     *
     * @param  Builder<static>  $query
     */
    public function scopeInActiveProjects(Builder $query): void
    {
        $path = static::projectPath();

        if ($path === null) {
            $query->whereNull($query->qualifyColumn('archived_at'));

            return;
        }

        $query->whereHas($path, fn (Builder $projects) => $projects->whereNull($projects->qualifyColumn('archived_at')));
    }
}
