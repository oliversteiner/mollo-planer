<?php

namespace App\Models\Concerns;

use App\Models\Project;
use App\Models\ProjectMember;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * What the planner adds to an account (Auftrag 126, K3a): the relations of User to the domain. User itself holds only
 * the account (role, 2FA, passkeys, tokens, agent fields); another app has a trait of its own here.
 */
trait HasPlannerRelations
{
    /**
     * Projects this user is a member of, with the role (pivot attribute "membership").
     *
     * @return BelongsToMany<Project, $this, ProjectMember, 'membership'>
     */
    public function projects(): BelongsToMany
    {
        return $this->belongsToMany(Project::class)
            ->using(ProjectMember::class)
            ->as('membership')
            ->withPivot('id', 'role_id')
            ->withTimestamps();
    }
}
