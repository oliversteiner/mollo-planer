<?php

namespace App\Support;

use App\Enums\Right;
use App\Models\Project;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Who keeps a project alive: the members who may delete it. Every project keeps at least one
 * (docs/rollen-funktionen-rechte.md §7.3). Only active people count: a deactivated one gets in nowhere and can look
 * after nothing (Auftrag 173). What a role allows is answered by App\Support\Rights; this class only
 * looks up the memberships.
 */
final class ProjectHolders
{
    /**
     * How many members hold the project (see Rights::holdsProject), not counting
     * $except. Every project keeps at least one (§7.3).
     */
    public static function count(Project $project, ?User $except = null): int
    {
        return $project->members()
            ->get()
            ->reject(fn (User $member): bool => $except !== null && $member->is($except))
            ->filter(fn (User $member): bool => ! $member->isDeactivated() && Rights::holdsProject($member, $member->getRelation('membership')->role))
            ->count();
    }

    /**
     * Ids of the projects somebody holds (see Rights::holdsProject), in one query.
     * The settings compare this before and after a change of roles or
     * functions, so no project loses its last holder that way (§7.3).
     * Projects in the trash do not count (docs/auftrag-m2.md §0a.3).
     *
     * @return list<int>
     */
    public static function heldProjectIds(): array
    {
        return DB::table('project_user')
            ->join('users', 'users.id', '=', 'project_user.user_id')
            ->join('projects', 'projects.id', '=', 'project_user.project_id')
            ->whereNull('projects.deleted_at')
            ->whereNull('users.deactivated_at')
            ->whereIn('project_user.role_id', Rights::roleIdsWith(Right::PROJECT_DELETE))
            ->whereIn('users.role_id', Rights::systemRoleIdsWithinCap(Right::PROJECT_DELETE))
            ->distinct()
            ->orderBy('project_user.project_id')
            ->pluck('project_user.project_id')
            ->map(fn (mixed $id): int => (int) $id)
            ->all();
    }

    /**
     * The projects that would be left without a holder if this person had
     * the system role $systemRole (null: the person is deleted). These are
     * the projects the person holds alone, when the cap of the new role
     * takes project.delete away. Every project keeps a holder, whoever acts
     * (§7.3, docs/fix-m1-abnahme.md F3.4). Projects in the trash do not count
     * (SoftDeletes): restoring one takes care of its holder (Deletion).
     *
     * @return list<Project>
     */
    public static function onlyHeldBy(User $user, ?Role $systemRole): array
    {
        if ($systemRole !== null && Rights::roleWithinCap($systemRole->id, Right::PROJECT_DELETE)) {
            return [];
        }

        return $user->projects()
            ->whereIn('project_user.role_id', Rights::roleIdsWith(Right::PROJECT_DELETE))
            ->orderBy('name')
            ->get()
            ->filter(fn (Project $project): bool => Rights::withinCap($user, Right::PROJECT_DELETE) && self::count($project, $user) === 0)
            ->values()
            ->all();
    }
}
