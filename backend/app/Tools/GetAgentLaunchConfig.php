<?php

namespace App\Tools;

use App\Core\Agents\AgentLaunchConfig;
use App\Core\Rights\CoreRight;
use App\Models\User;
use App\Support\Rights;

/**
 * What the launch command (mollo-planer agent, Auftrag 79) needs, with the person's own access (Auftrag 76 E, decision
 * Oliver 08.12.2026): the agents the person manages with persona and shared rules as Markdown, their projects and the
 * address of the MCP server. Never a token. Only with agents.manage; nobody else is even offered the tool, so the
 * fixed part of tools/list stays the same for everyone else. Agent accounts never have the right.
 */
class GetAgentLaunchConfig extends Tool
{
    public function name(): string
    {
        return 'agent_launch_config';
    }

    public function description(): string
    {
        return 'For the launch command: agents you manage (persona and shared rules as Markdown, projects, model) and the MCP address. Needs agents.manage. Never tokens.';
    }

    public function schema(): array
    {
        return Schema::input([
            'agent' => Schema::string('Only this agent: the part of its identifier before "@" (bob-2).'),
        ]);
    }

    public function readOnly(): bool
    {
        return true;
    }

    public function offeredTo(?User $user): bool
    {
        return $user !== null && Rights::allows($user, CoreRight::AGENTS_MANAGE);
    }

    public function handle(User $actor, array $arguments): ToolResult
    {
        $input = $this->validate($arguments, ['agent' => ['nullable', 'string', 'max:80']]);

        if (! $this->offeredTo($actor)) {
            return ToolResult::error('Needs the right agents.manage.');
        }

        $config = AgentLaunchConfig::for($actor);

        if (($input['agent'] ?? null) !== null) {
            $config['agents'] = array_values(array_filter($config['agents'], fn (array $agent): bool => $agent['slug'] === mb_strtolower($input['agent'])));

            if ($config['agents'] === []) {
                return ToolResult::error('No agent with this identifier.');
            }
        }

        return ToolResult::json($config);
    }
}
