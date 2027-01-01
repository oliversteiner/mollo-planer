<?php

namespace App\Services;

use App\Core\Accounts\AccountHoldings;
use App\Models\User;
use App\Policies\UserPolicy;
use App\Support\Rights;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Container\Attributes\Tag;

/**
 * Deletes an account, for the mutation deleteUser and the server console (app:user-delete): the last person with users.manage or roles.manage stays, and the app may keep an account through AccountHoldings.
 * An agent account goes another way, so it is refused here.
 */
class UserDeletion
{
    /**
     * @param  iterable<AccountHoldings>  $holdings
     */
    public function __construct(#[Tag(AccountHoldings::TAG)] private readonly iterable $holdings) {}

    /**
     * The reason why the account must not be deleted, in words; null if it may.
     */
    public function refusal(User $user): ?string
    {
        if ($user->isAgent()) {
            return __('console.user_delete.agent');
        }

        foreach (UserPolicy::PROTECTED_RIGHTS as $right) {
            if (Rights::allows($user, $right) && Rights::countUsersWith($right, $user) === 0) {
                return __('roles.last_holder', ['right' => $right->label()]);
            }
        }

        foreach ($this->holdings as $holdings) {
            $refusal = $holdings->refusal($user);

            if ($refusal !== null) {
                return $refusal;
            }
        }

        return null;
    }

    /**
     * What goes with the account, to show before it is deleted.
     *
     * @return array<string, int>
     */
    public function contentOf(User $user): array
    {
        $content = [];

        foreach ($this->holdings as $holdings) {
            $content += $holdings->counts($user);
        }

        return $content;
    }

    /**
     * Deletes the account in one transaction (database cascades and nulls; the observer removes the avatar and the
     * tokens). The rules are checked again under the lock of AccountChange, whoever asked refusal() before.
     *
     * @param  User|null  $actor  null: the server console
     * @return string|null why the account stays; null once it is gone
     *
     * @throws AuthorizationException the acting person lost the right meanwhile
     */
    public function delete(User $user, ?User $actor = null): ?string
    {
        return AccountChange::run(function () use ($user): ?string {
            $current = $user->fresh();
            $refusal = $current === null ? null : $this->refusal($current);

            if ($refusal === null) {
                $current?->delete();
            }

            return $refusal;
        }, $actor);
    }
}
