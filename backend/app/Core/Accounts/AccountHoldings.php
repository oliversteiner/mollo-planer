<?php

namespace App\Core\Accounts;

use Illuminate\Database\Eloquent\Model;

/**
 * What the app holds for an account, asked before the account is deleted (Auftrag 126, K3b). The base knows none of
 * it: the app tags its implementations with TAG. Cleaning up is not part of this: the app's data follows the account
 * through its foreign keys (cascade or null).
 */
interface AccountHoldings
{
    public const string TAG = 'account.holdings';

    /** Why the app's data keeps the account from being deleted, in words; null if it may be deleted. */
    public function refusal(Model $account): ?string;

    /**
     * What goes with the account, as numbers by kind, to show before it is deleted.
     *
     * @return array<string, int>
     */
    public function counts(Model $account): array;
}
