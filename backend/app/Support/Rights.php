<?php

namespace App\Support;

use App\Core\Rights\CoreRight;
use App\Core\Rights\RegisteredRight;
use App\Core\Rights\RightsCatalog;
use App\Core\Rights\RightsScope;
use App\Models\Role;
use App\Models\RoleFunction;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * The single service that answers "may this person do this?". Policies ask
 * only this class. The rights of a role come from the tables roles,
 * functions, function_rights and role_functions (seeded from
 * config/permissions.php). No other code compares roles.
 *
 * An area is known only through the contract RightsScope (a project is one
 * kind of area), never as a model.
 *
 * Rules that are not rights (nobody edits someone else's comment, the last
 * owner stays) belong in the respective policy or in ProjectMembership.
 */
final class Rights
{
    /**
     * Rights and project cap per role, read once per request.
     *
     * @var array<int, array{rights: list<string>, cap: list<string>|null}>
     */
    private static array $grants = [];

    /**
     * Rights per function, read once per request.
     *
     * @var array<int, list<string>>|null
     */
    private static ?array $functionRights = null;

    /** The rights of the base and those the app registered. */
    public static function catalog(): RightsCatalog
    {
        return app(RightsCatalog::class);
    }

    /**
     * All rights of one scope, in the order of the catalog.
     *
     * @return list<RegisteredRight>
     */
    public static function ofScope(string $scope): array
    {
        return self::catalog()->ofScope($scope);
    }

    /** May this person see every area, even without membership? */
    public static function viewsAllAreas(?User $user): bool
    {
        return self::allows($user, self::catalog()->viewAllAreas);
    }

    /** Forget what was read, after the rights changed. */
    public static function clearCache(): void
    {
        self::$grants = [];
        self::$functionRights = null;
        Role::forgetRegistry();
    }

    /**
     * May this person do this? A system right needs no area. Every other
     * right needs the area it is asked for, of the kind the right belongs
     * to; without one the answer is no. Guests (no user) have no right.
     */
    public static function allows(?User $user, RegisteredRight $right, ?RightsScope $scope = null): bool
    {
        if ($user === null) {
            return false;
        }

        if ($right->isSystem()) {
            return ! self::neverForAgents($user, $right) && in_array($right->value, self::grantOf($user->role_id)['rights'], true);
        }

        if ($scope === null || $right->scope() !== $scope->rightsKind() || ! self::withinArchive($scope, $right)) {
            return false;
        }

        if (self::allows($user, self::catalog()->manageAllAreas)) {
            return true;
        }

        return self::withinCap($user, $right)
            && self::roleAllows(self::roleIn($scope, $user), $right);
    }

    /**
     * Everything this person may do: the system rights without an area
     * (viewerRights), the rights of its kind within one (Project.viewerRights).
     *
     * @return list<RegisteredRight>
     */
    public static function rightsOf(User $user, ?RightsScope $scope = null): array
    {
        if ($scope === null) {
            return array_values(array_filter(self::rightsOfRole($user->role), fn (RegisteredRight $right): bool => ! self::neverForAgents($user, $right)));
        }

        $rights = self::allows($user, self::catalog()->manageAllAreas)
            ? self::ofScope($scope->rightsKind())
            : array_filter(self::rightsOfRole(self::roleIn($scope, $user)), fn (RegisteredRight $right): bool => $right->scope() === $scope->rightsKind() && self::withinCap($user, $right));

        return array_values(array_filter($rights, fn (RegisteredRight $right): bool => self::withinArchive($scope, $right)));
    }

    /**
     * Rights an agent account never has, whatever its role (Auftrag 39: prices, customers and invoices never reach an
     * agent or the connector; Auftrag 76: agents do not manage agents). Checked here, so a role that carries the right
     * cannot hand it to an agent either.
     */
    public static function neverForAgents(User $user, RegisteredRight $right): bool
    {
        return $right->isNeverForAgents() && $user->isAgent();
    }

    /**
     * The rights a role grants, in the order of the catalog. Rights of the
     * other scope and unknown texts in the table grant nothing. A missing
     * role has none.
     *
     * @return list<RegisteredRight>
     */
    public static function rightsOfRole(?Role $role): array
    {
        if ($role === null) {
            return [];
        }

        $granted = self::grantOf($role->id)['rights'];

        return array_values(array_filter(
            self::ofScope($role->scope),
            fn (RegisteredRight $right): bool => in_array($right->value, $granted, true),
        ));
    }

    /**
     * The rights of a function, in the order of the catalog. Rights of the
     * other scope and unknown texts in the table are left out.
     *
     * @return list<RegisteredRight>
     */
    public static function rightsOfFunction(RoleFunction $function): array
    {
        if (self::$functionRights === null) {
            self::$functionRights = [];
            foreach (DB::table('function_rights')->get(['function_id', 'right']) as $row) {
                self::$functionRights[(int) $row->function_id][] = $row->right;
            }
        }

        $stored = self::$functionRights[$function->id] ?? [];

        return array_values(array_filter(
            self::ofScope($function->scope),
            fn (RegisteredRight $right): bool => in_array($right->value, $stored, true),
        ));
    }

    /** Does the role grant the right? A missing role grants nothing. */
    public static function roleAllows(?Role $role, RegisteredRight $right): bool
    {
        return $role !== null
            && $right->scope() === $role->scope
            && in_array($right->value, self::grantOf($role->id)['rights'], true);
    }

    /**
     * System rights of a system role. Takes the role or the enum of a
     * shipped key (seeders, tests).
     *
     * @return list<RegisteredRight>
     */
    public static function systemRightsOf(?Role $role): array
    {
        return self::rightsOfRole($role);
    }

    /**
     * Does this project role have the project right? Takes the role or the
     * enum of a shipped key (seeders, tests).
     */
    public static function projectRoleAllows(?Role $role, RegisteredRight $right): bool
    {
        return self::roleAllows($role, $right);
    }

    /**
     * @return list<RegisteredRight>
     */
    public static function projectRightsOfRole(?Role $role): array
    {
        return self::rightsOfRole($role);
    }

    /**
     * Ids of the roles that grant the right.
     *
     * @return list<int>
     */
    public static function roleIdsWith(RegisteredRight $right): array
    {
        return array_values(array_map(
            fn (Role $role): int => $role->id,
            array_filter(Role::ofScope($right->scope()), fn (Role $role): bool => self::roleAllows($role, $right)),
        ));
    }

    /**
     * May the actor change a membership from $currentRole to $newRole?
     * Null means "not a member" (add) or "remove". A role that carries
     * project.delete or owner.manage is granted or taken away only with
     * owner.manage (docs/rollen-funktionen-rechte.md, §7.4). The rule looks
     * at the rights of the roles, never at their names.
     */
    public static function canChangeMembership(User $actor, RightsScope $scope, ?Role $currentRole, ?Role $newRole): bool
    {
        if (! self::allows($actor, CoreRight::MEMBERS_MANAGE, $scope)) {
            return false;
        }

        $touchesOwnership = self::isOwnershipRole($currentRole) || self::isOwnershipRole($newRole);

        return ! $touchesOwnership || self::allows($actor, CoreRight::OWNER_MANAGE, $scope);
    }

    /**
     * Does the role carry project.delete or owner.manage? Such a role is
     * handled only by people with owner.manage.
     */
    public static function isOwnershipRole(?Role $role): bool
    {
        return self::projectRoleAllows($role, self::catalog()->deleteArea)
            || self::projectRoleAllows($role, CoreRight::OWNER_MANAGE);
    }

    /**
     * Would this member keep the project alive, that is: may they delete it
     * through their project role (within the cap of their system role)?
     * projects.manageAny does not count, it is no membership.
     */
    public static function holdsProject(User $member, ?Role $role): bool
    {
        return self::projectRoleAllows($role, self::catalog()->deleteArea)
            && self::withinCap($member, self::catalog()->deleteArea);
    }

    /**
     * How many approved, active people have this system right, not counting $except.
     * Used for the rule that somebody always keeps users.manage and
     * roles.manage (§7.1).
     */
    public static function countUsersWith(RegisteredRight $right, ?User $except = null): int
    {
        return User::query()
            ->whereIn('role_id', self::roleIdsWith($right))
            ->whereNotNull('approved_at')
            ->whereNull('deactivated_at')
            ->when($except !== null, fn (Builder $users) => $users->whereKeyNot($except->getKey()))
            ->count();
    }

    /**
     * May this user see the area at all? Users who may view all projects
     * and members can.
     */
    public static function canView(User $user, RightsScope $scope): bool
    {
        return self::viewsAllAreas($user)
            || $scope->roleIdOf($user) !== null;
    }

    /**
     * The query version of canView(): restrict a query of
     * areas (with the relation "members", see RightsScope) to those the user
     * may see. Guests see nothing, admins everything.
     *
     * @param  Builder<covariant Model>  $projects
     */
    public static function constrainToVisibleProjects(Builder $projects, ?User $user): void
    {
        if ($user === null) {
            $projects->whereRaw('1 = 0');

            return;
        }

        if (self::viewsAllAreas($user)) {
            return;
        }

        $projects->whereHas('members', fn (Builder $members) => $members->whereKey($user->getKey()));
    }

    /**
     * Refused only because the area is archived: the person sees the
     * area, and the right ends with the archive. The policies then say
     * so instead of a plain "unauthorized"; strangers learn nothing.
     * A right of another kind never holds here, so the archive is not why.
     */
    public static function refusedByArchive(User $user, RegisteredRight $right, RightsScope $scope): bool
    {
        return $right->scope() === $scope->rightsKind()
            && ! self::withinArchive($scope, $right)
            && self::canView($user, $scope);
    }

    /**
     * An archived area allows only the rights that hold when archived
     * (RegisteredRight::holdsWhenArchived), for projects.manageAny too.
     */
    private static function withinArchive(RightsScope $scope, RegisteredRight $right): bool
    {
        return ! $scope->isArchived() || $right->holdsWhenArchived();
    }

    /** The project cap of the user's system role allows this right (null cap = all). */
    public static function withinCap(User $user, RegisteredRight $right): bool
    {
        return self::roleWithinCap($user->role_id, $right);
    }

    /** The same for the id of a system role. No role: a cap that allows nothing. */
    public static function roleWithinCap(int|string|null $systemRoleId, RegisteredRight $right): bool
    {
        $cap = self::grantOf($systemRoleId)['cap'];

        return $cap === null || in_array($right->value, $cap, true);
    }

    /**
     * Ids of the system roles whose project cap lets the right through.
     *
     * @return list<int>
     */
    public static function systemRoleIdsWithinCap(RegisteredRight $right): array
    {
        return array_values(array_map(
            fn (Role $role): int => $role->id,
            array_filter(Role::ofScope(Role::SCOPE_SYSTEM), fn (Role $role): bool => self::roleWithinCap($role->id, $right)),
        ));
    }

    /** The role of the person in the area, null if they are not a member. */
    private static function roleIn(RightsScope $scope, User $user): ?Role
    {
        return Role::cached($scope->roleIdOf($user));
    }

    /**
     * Rights and cap of one role. All roles are read in one query the first
     * time, so the number of queries does not grow with the number of roles.
     * No role, or an unknown one: no rights and a cap that allows nothing.
     *
     * @return array{rights: list<string>, cap: list<string>|null}
     */
    private static function grantOf(int|string|null $roleId): array
    {
        if ($roleId === null) {
            return ['rights' => [], 'cap' => []];
        }

        if (self::$grants === []) {
            self::loadGrants();
        }

        return self::$grants[(int) $roleId] ?? ['rights' => [], 'cap' => []];
    }

    private static function loadGrants(): void
    {
        $rows = DB::table('roles')
            ->leftJoin('role_functions', 'role_functions.role_id', '=', 'roles.id')
            ->leftJoin('function_rights', 'function_rights.function_id', '=', 'role_functions.function_id')
            ->select(['roles.id', 'roles.project_cap', 'function_rights.right'])
            ->get();

        $grants = [];
        foreach ($rows as $row) {
            $grants[$row->id] ??= [
                'rights' => [],
                'cap' => $row->project_cap === null ? null : json_decode($row->project_cap, true),
            ];
            if ($row->right !== null) {
                $grants[$row->id]['rights'][] = $row->right;
            }
        }

        foreach ($grants as $id => $grant) {
            $grants[$id]['rights'] = array_values(array_unique($grant['rights']));
        }

        self::$grants = $grants;
    }
}
