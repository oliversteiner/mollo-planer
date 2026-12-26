<?php

namespace App\Core\Agents;

use App\Models\User;
use App\Support\McpTokens;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;

/**
 * Reads agents for the page "Agenten" and the CLI (Auftrag 76 C and E) with a fixed number of queries, whatever the
 * number of agents: profile and template, connector accesses, and the projects of each agent that the reading person
 * may see (other memberships stay invisible). The relations are loaded once and read by AgentFields.
 */
final class AgentDirectory
{
    /** An access that runs out within this time counts as "running out" (frontend utils/agent-access.ts). */
    public const EXPIRING_WITHIN_DAYS = 14;

    /**
     * @return Collection<int, User>
     */
    public static function all(User $viewer): Collection
    {
        return self::load(User::query()->where('is_agent', true)->orderBy('name')->orderBy('id')->get(), $viewer);
    }

    public static function find(User $viewer, int|string $id): ?User
    {
        $agent = User::query()->where('is_agent', true)->whereKey($id)->first();

        return $agent === null ? null : self::load(new Collection([$agent]), $viewer)->first();
    }

    /**
     * @param  Collection<int, User>  $agents
     * @return Collection<int, User>
     */
    public static function load(Collection $agents, User $viewer): Collection
    {
        $agents->load([
            'agentProfile.template',
            'tokens' => fn (Relation $tokens) => $tokens->whereJsonContains('abilities', McpTokens::ABILITY)->latest('id'),
            ...app(AgentAreas::class)->visibleTo($viewer),
        ]);

        return $agents;
    }

    /**
     * none, active, expiring or expired: the same rule as the indicator of the list of users.
     */
    public static function accessState(User $agent): string
    {
        $tokens = $agent->tokens;

        if ($tokens->isEmpty()) {
            return 'NONE';
        }

        $valid = $tokens->filter(fn ($token) => $token->expires_at === null || $token->expires_at->isFuture());

        if ($valid->isEmpty()) {
            return 'EXPIRED';
        }

        if ($valid->contains(fn ($token) => $token->expires_at === null)) {
            return 'ACTIVE';
        }

        return $valid->max(fn ($token) => $token->expires_at)->lt(now()->addDays(self::EXPIRING_WITHIN_DAYS)) ? 'EXPIRING' : 'ACTIVE';
    }

    /** The latest use of any of its accesses. */
    public static function lastActiveAt(User $agent): ?\DateTimeInterface
    {
        return $agent->tokens->max(fn ($token) => $token->last_used_at);
    }

    /**
     * The visible areas (loaded by load()).
     *
     * @return Collection<int, covariant Model>
     */
    public static function projects(User $agent): Collection
    {
        return app(AgentAreas::class)->of($agent);
    }
}
