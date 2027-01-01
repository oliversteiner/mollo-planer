<?php

namespace App\GraphQL\Resolvers;

use App\GraphQL\Concerns\ResolvesViewer;
use App\Models\User;
use App\Support\McpTokens;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;
use Laravel\Passkeys\Passkey;
use Laravel\Sanctum\PersonalAccessToken;
use Nuwave\Lighthouse\Support\Contracts\GraphQLContext;

/**
 * User.twoFactorConfirmed, hasPasskey, passkeys and apiTokens: how an account is
 * secured. The person and admins see the flags (UserPolicy::viewSecurity),
 * only the person sees the list of passkeys; for everyone else null.
 */
class UserSecurity
{
    use ResolvesViewer;

    /**
     * @param  array<string, mixed>  $args
     */
    public function twoFactorConfirmed(User $user, array $args, GraphQLContext $context): ?bool
    {
        return $this->viewer($context)->can('viewSecurity', $user)
            ? $user->two_factor_confirmed_at !== null
            : null;
    }

    /**
     * @param  array<string, mixed>  $args
     */
    public function hasPasskey(User $user, array $args, GraphQLContext $context): ?bool
    {
        // Loaded for the whole list by @with, so a user list makes one query.
        return $this->viewer($context)->can('viewSecurity', $user)
            ? $user->passkeys->isNotEmpty()
            : null;
    }

    /**
     * Only for those who manage users; whether the account is active at all is User.isActive, for everyone.
     *
     * @param  array<string, mixed>  $args
     */
    public function deactivatedAt(User $user, array $args, GraphQLContext $context): ?CarbonInterface
    {
        return $this->viewer($context)->can('viewAny', User::class) ? $user->deactivated_at : null;
    }

    /**
     * @param  array<string, mixed>  $args
     * @return Collection<int, Passkey>|null
     */
    public function passkeys(User $user, array $args, GraphQLContext $context): ?Collection
    {
        return $this->viewer($context)->is($user)
            ? $user->passkeys()->latest('id')->get()
            : null;
    }

    /**
     * Only the tokens made for Claude (ability "mcp"). Yours; for an agent account also for those who manage
     * users (name and dates, never the value). Nobody else sees a person's list.
     *
     * @param  array<string, mixed>  $args
     * @return Collection<int, PersonalAccessToken>|null
     */
    public function apiTokens(User $user, array $args, GraphQLContext $context): ?Collection
    {
        $viewer = $this->viewer($context);

        return $viewer->is($user) || ($user->isAgent() && $viewer->can('manageAgentAccess', User::class))
            ? $user->tokens()->whereJsonContains('abilities', McpTokens::ABILITY)->latest('id')->get()
            : null;
    }
}
