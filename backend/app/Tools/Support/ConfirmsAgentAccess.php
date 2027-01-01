<?php

namespace App\Tools\Support;

use App\Core\Agents\AgentDirectory;
use App\Core\Agents\AgentLaunchConfig;
use App\Core\Rights\CoreRight;
use App\Models\User;
use App\Support\Rights;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;

/**
 * The checks shared by create_agent_token and revoke_agent_token (Auftrag 79, decision Oliver 10.12.2026): the right
 * agents.manage, the password of the person as the fresh confirmation (GraphQL asks for it in the session; the command
 * line tool has none, so it sends it with the call) and the agent by the part of its identifier before "@". Wrong
 * passwords are limited per person. The password is never stored, logged or repeated.
 */
trait ConfirmsAgentAccess
{
    /** Wrong passwords per person and minute before the tool refuses for a while. */
    private const PASSWORD_ATTEMPTS = 5;

    public function offeredTo(?User $user): bool
    {
        return $user !== null && Rights::allows($user, CoreRight::AGENTS_MANAGE);
    }

    public function personalTokenOnly(): bool
    {
        return true;
    }

    /** Null when the password is right; else the reason as a sentence for the person. */
    protected function passwordRefusal(User $actor, string $password): ?string
    {
        $key = 'agent-token-password:'.$actor->getKey();

        if (RateLimiter::tooManyAttempts($key, self::PASSWORD_ATTEMPTS)) {
            return 'Too many wrong passwords. Try again in '.RateLimiter::availableIn($key).' seconds.';
        }

        if (! Hash::check($password, (string) $actor->password)) {
            RateLimiter::hit($key, 60);

            return 'The password is wrong.';
        }

        RateLimiter::clear($key);

        return null;
    }

    /** One of the agents the person manages, by the part of its identifier before "@" (bob-2). */
    protected function agentBySlug(User $actor, string $slug): ?User
    {
        $slug = mb_strtolower(trim($slug));

        return AgentDirectory::all($actor)->first(fn (User $agent): bool => AgentLaunchConfig::slug($agent->email) === $slug);
    }
}
