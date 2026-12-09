<?php

namespace App\Core\Agents\GraphQL;

use App\Core\Agents\AgentDirectory;
use App\Core\Agents\AgentLaunchConfig;
use App\Core\Agents\AgentSharedRules;
use App\Core\Agents\AgentTemplate;
use App\GraphQL\Concerns\ResolvesViewer;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Nuwave\Lighthouse\Support\Contracts\GraphQLContext;

/** Reading agents, templates, shared rules and the launch configuration. The right is checked by the schema (@can). */
class AgentQueries
{
    use ResolvesViewer;

    /**
     * @return Collection<int, User>
     */
    public function agents(mixed $root, array $args, GraphQLContext $context): Collection
    {
        return AgentDirectory::all($this->viewer($context));
    }

    /**
     * @param  array{id: int|string}  $args
     */
    public function agent(mixed $root, array $args, GraphQLContext $context): ?User
    {
        return AgentDirectory::find($this->viewer($context), $args['id']);
    }

    /**
     * @return Collection<int, AgentTemplate>
     */
    public function templates(): Collection
    {
        return AgentTemplate::query()->withCount('profiles')->orderByDesc('is_builtin')->orderBy('sort')->orderBy('name')->orderBy('id')->get();
    }

    /**
     * @param  array{id: int|string}  $args
     */
    public function template(mixed $root, array $args): ?AgentTemplate
    {
        return AgentTemplate::query()->withCount('profiles')->find($args['id']);
    }

    /**
     * @return array<string, mixed>
     */
    public function sharedRules(): array
    {
        return AgentSharedRules::current();
    }

    /**
     * @return list<string>
     */
    public function models(): array
    {
        return array_values((array) config('agents.models'));
    }

    /**
     * @return array<string, mixed>
     */
    public function launchConfig(mixed $root, array $args, GraphQLContext $context): array
    {
        return AgentLaunchConfig::for($this->viewer($context));
    }
}
