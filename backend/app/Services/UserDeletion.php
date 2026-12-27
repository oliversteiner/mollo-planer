<?php

namespace App\Services;

use App\Core\Accounts\AccountHoldings;
use App\Models\User;
use App\Policies\UserPolicy;
use App\Support\Rights;
use Illuminate\Container\Attributes\Tag;
use Illuminate\Support\Facades\DB;

/**
 * The rules for deleting an account, for the server console (app:user-delete). They are the ones of the mutation
 * deleteUser (UserPolicy::delete and the validator KeepsProjectHolders) minus "not yourself", because nobody acts here:
 * the last person with users.manage or roles.manage stays, and the app may keep an account through AccountHoldings.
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
     * Deletes the account like deleteUser does, in one transaction (database cascades and nulls; the observer removes
     * the avatar and the tokens). The caller has asked refusal() before.
     */
    public function delete(User $user): void
    {
        DB::transaction(fn () => $user->delete());
    }
}
