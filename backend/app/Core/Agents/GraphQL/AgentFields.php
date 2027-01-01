<?php

namespace App\Core\Agents\GraphQL;

use App\Core\Agents\AgentDirectory;
use App\Core\Agents\AgentLaunchConfig;
use App\Core\Agents\AgentTemplate;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\PersonalAccessToken;
use Nuwave\Lighthouse\Support\Contracts\GraphQLContext;

/**
 * The fields of the type Agent on an agent account (User). The relations come loaded from AgentDirectory, so a list of
 * agents costs a fixed number of queries.
 */
class AgentFields
{
    /** Set by createAgent for its own answer only (newToken). */
    public const NEW_TOKEN = 'agent_new_token';

    /**
     * User.agent: the same account as an agent, with its relations loaded for the reading person; null for a person and
     * for whoever may not manage agent accounts (agents.manage or users.manage, as createAgent). The token of createAgent stays on the model it was set on.
     */
    public function ofUser(User $user, array $args, GraphQLContext $context): ?User
    {
        $viewer = $context->user();

        if (! $user->isAgent() || ! $viewer instanceof User || ! $viewer->can('manageAgentAccess', User::class)) {
            return null;
        }

        return AgentDirectory::load(new Collection([$user]), $viewer)->first();
    }

    public function slug(User $agent): string
    {
        return AgentLaunchConfig::slug($agent->email);
    }

    public function user(User $agent): User
    {
        return $agent;
    }

    public function hasProfile(User $agent): bool
    {
        return $agent->agentProfile !== null;
    }

    public function isActive(User $agent): bool
    {
        return ! $agent->isDeactivated();
    }

    public function roleLabel(User $agent): ?string
    {
        return $agent->agentProfile?->role_label;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function instructions(User $agent): ?array
    {
        return $agent->agentProfile?->instructions;
    }

    public function defaultModel(User $agent): ?string
    {
        return $agent->agentProfile?->default_model;
    }

    public function tool(User $agent): ?string
    {
        return $agent->agentProfile?->tool;
    }

    public function startPrompt(User $agent): ?string
    {
        return $agent->agentProfile?->start_prompt;
    }

    public function template(User $agent): ?AgentTemplate
    {
        return $agent->agentProfile?->template;
    }

    public function templateCopiedAt(User $agent): ?Carbon
    {
        return $agent->agentProfile?->template_copied_at;
    }

    /**
     * @return Collection<int, covariant Model>
     */
    public function projects(User $agent): Collection
    {
        return AgentDirectory::projects($agent);
    }

    /**
     * @return Collection<int, PersonalAccessToken>
     */
    public function apiTokens(User $agent): Collection
    {
        return $agent->tokens;
    }

    public function accessState(User $agent): string
    {
        return AgentDirectory::accessState($agent);
    }

    public function lastActiveAt(User $agent): ?\DateTimeInterface
    {
        return AgentDirectory::lastActiveAt($agent);
    }

    /**
     * @return array{token: PersonalAccessToken, plainTextToken: string}|null
     */
    public function newToken(User $agent): ?array
    {
        $token = $agent->getAttribute(self::NEW_TOKEN);

        return is_array($token) ? $token : null;
    }
}
