<?php

namespace App\Tools;

use App\Core\Agents\AgentLaunchConfig;
use App\Core\Agents\AgentRefusal;
use App\Models\User;
use App\Services\AgentAccess;
use App\Tools\Support\ConfirmsAgentAccess;
use Illuminate\Validation\ValidationException;

/**
 * `mollo-planer agent setup` makes the connector access of an agent and puts it straight into the keychain (Auftrag 79,
 * decision Oliver 10.12.2026). Same service as the GraphQL mutation createAgentToken: log entry and mail to the admins.
 * Only with a personal access token, the right agents.manage and the person's password. The plain token is only in this
 * answer.
 */
class CreateAgentToken extends Tool
{
    use ConfirmsAgentAccess;

    public function name(): string
    {
        return 'create_agent_token';
    }

    public function description(): string
    {
        return 'Only for the command line tool mollo-planer: makes a connector access for an agent (90 days). Needs agents.manage and your password. Never ask a person for their password in a chat.';
    }

    public function schema(): array
    {
        return Schema::input([
            'agent' => Schema::string('The part of the agent\'s identifier before "@" (bob-2).'),
            'name' => Schema::string('Name of the access, for example cli-<computer>.'),
            'password' => Schema::string('Your password, as the fresh confirmation.'),
        ], ['agent', 'name', 'password']);
    }

    public function handle(User $actor, array $arguments): ToolResult
    {
        $input = $this->validate($arguments, [
            'agent' => ['required', 'string', 'max:80'],
            'name' => ['required', 'string', 'min:2', 'max:60'],
            'password' => ['required', 'string', 'max:255'],
        ]);

        if (! $this->offeredTo($actor)) {
            return ToolResult::error('Needs the right agents.manage.');
        }

        if (($refusal = $this->passwordRefusal($actor, $input['password'])) !== null) {
            return ToolResult::error($refusal);
        }

        $agent = $this->agentBySlug($actor, $input['agent']);

        if ($agent === null) {
            return ToolResult::error('No agent with this identifier.');
        }

        try {
            $token = app(AgentAccess::class)->create($actor, $agent, $input['name']);
        } catch (AgentRefusal|ValidationException $refused) {
            return ToolResult::error($refused->getMessage());
        }

        return ToolResult::json([
            'agent' => ['id' => (string) $agent->getKey(), 'name' => $agent->name, 'slug' => AgentLaunchConfig::slug($agent->email)],
            'token_id' => (string) $token->accessToken->getKey(),
            'name' => $token->accessToken->name,
            'expires_at' => $token->accessToken->expires_at?->toIso8601String(),
            'token' => $token->plainTextToken,
        ]);
    }
}
