<?php

namespace App\Services;

use App\Core\Identity\OAuthTokens;
use App\GraphQL\Errors\AccountRefusal;
use App\Models\Role;
use App\Models\User;
use App\Policies\UserPolicy;
use App\Support\Rights;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Password;

/**
 * Deactivates and reactivates a person (Auftrag 111): the mutations deactivateUser and reactivateUser and the command
 * app:user-deactivate use the same steps and the same limits. A deactivated person gets in nowhere; data, memberships,
 * passkeys and the authenticator app stay, so reactivating needs no new setup. Agents have their own way
 * (App\Core\Agents\AgentAdministration).
 */
class UserDeactivation
{
    public function __construct(private readonly UserSecurity $security) {}

    /**
     * Locks the account and ends everything that is signed in. Doing it twice keeps the first date.
     *
     * @param  User|null  $actor  null: the server console
     * @return array{tokens: int, sessions: ?int}
     *
     * @throws AccountRefusal
     */
    public function deactivate(User $user, ?User $actor = null): array
    {
        return DB::transaction(function () use ($user, $actor): array {
            // One at a time: two admins who deactivate each other at the same moment must not both succeed.
            Role::query()->where('scope', Role::SCOPE_SYSTEM)->orderBy('id')->lockForUpdate()->pluck('id');
            $user->refresh();
            $this->assertAllowed($user, $actor);

            $user->forceFill(['deactivated_at' => $user->deactivated_at ?? now()])->save();
            $ended = $this->security->revokeAccess($user);
            $ended['tokens'] += OAuthTokens::revokeAll($user->getKey());
            // Reset links and invitations share one table.
            Password::broker()->deleteToken($user);

            $this->log('Person deactivated.', $user, $actor, ['revoked_accesses' => $ended['tokens'], 'ended_sessions' => $ended['sessions']]);

            return $ended;
        });
    }

    /**
     * The person gets in again with the password and the factor they had; the revoked accesses stay revoked.
     *
     * @throws AccountRefusal
     */
    public function reactivate(User $user, ?User $actor = null): void
    {
        if ($user->isAgent()) {
            throw new AccountRefusal(AccountRefusal::AGENT_ACCOUNT, (string) $user->name);
        }

        if (! $user->isDeactivated()) {
            return;
        }

        // What a request at the moment of the deactivation may have left behind does not come back to life.
        OAuthTokens::revokeAll($user->getKey());
        $user->forceFill(['deactivated_at' => null])->save();
        $this->log('Person reactivated.', $user, $actor);
    }

    /**
     * @throws AccountRefusal
     */
    private function assertAllowed(User $user, ?User $actor): void
    {
        if ($user->isAgent()) {
            throw new AccountRefusal(AccountRefusal::AGENT_ACCOUNT, (string) $user->name);
        }

        if ($actor !== null && $user->is($actor)) {
            throw new AccountRefusal(AccountRefusal::OWN_ACCOUNT, (string) $user->name);
        }

        if ($user->isDeactivated()) {
            return;
        }

        foreach (UserPolicy::PROTECTED_RIGHTS as $right) {
            if (Rights::allows($user, $right) && Rights::countUsersWith($right, $user) === 0) {
                throw new AccountRefusal(AccountRefusal::LAST_ADMIN, (string) $user->name);
            }
        }
    }

    /**
     * Who did it and to whom; never an address.
     *
     * @param  array<string, int|null>  $context
     */
    private function log(string $message, User $user, ?User $actor, array $context = []): void
    {
        DB::afterCommit(fn () => Log::warning($message, [
            'by' => $actor === null ? 'console' : (string) $actor->getKey(),
            'user_id' => $user->getKey(),
            'environment' => app()->environment(),
        ] + $context));
    }
}
