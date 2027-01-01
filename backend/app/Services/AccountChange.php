<?php

namespace App\Services;

use App\Core\Rights\CoreRight;
use App\Models\Role;
use App\Models\User;
use App\Support\Rights;
use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Changes that can cost the app its last active admin: a new system role, deleting, deactivating, and what a role or a
 * function may do (Auftrag 173). They run one at a time, so two admins who do it to each other at the same moment never
 * both succeed.
 */
final class AccountChange
{
    /**
     * The closure reads the account again and checks every limit itself; what was checked before may have changed while
     * this waited.
     *
     * @template T
     *
     * @param  Closure(?User): T  $change  gets the acting person as they are now
     * @param  User|null  $actor  null: the server console
     * @param  CoreRight  $right  what the acting person needs for the change
     * @return T
     *
     * @throws AuthorizationException the acting person lost the right or the account meanwhile
     * @throws ValidationException a limit the change checks
     */
    public static function run(Closure $change, ?User $actor = null, CoreRight $right = CoreRight::USERS_MANAGE): mixed
    {
        return DB::transaction(function () use ($change, $actor, $right): mixed {
            // First in the transaction: MariaDB (repeatable read) shows the state of the first plain read until the end.
            Role::query()->where('scope', Role::SCOPE_SYSTEM)->orderBy('id')->lockForUpdate()->pluck('id');
            Rights::clearCache();

            if ($actor !== null) {
                $actor = $actor->fresh();

                if ($actor === null || $actor->isDeactivated() || ! Rights::allows($actor, $right)) {
                    throw new AuthorizationException;
                }
            }

            return $change($actor);
        });
    }
}
