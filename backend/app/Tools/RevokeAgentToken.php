<?php

namespace App\Tools;

use App\Models\User;
use App\Services\AgentAccess;
use App\Tools\Support\ConfirmsAgentAccess;
use Illuminate\Validation\ValidationException;

/**
 * `mollo-planer agent setup --new-token` revokes the access it replaces (Auftrag 79). Same service and same conditions as
 * create_agent_token; log entry and mail to the admins.
 */
class RevokeAgentToken extends Tool
{
    use ConfirmsAgentAccess;

    public function name(): string
    {
        return 'revoke_agent_token';
    }

    public function description(): string
    {
        return 'Only for the command line tool mollo-planer: revokes one connector access of an agent. Needs agents.manage and your password.';
    }

    public function schema(): array
    {
        return Schema::input([
            'agent' => Schema::string('The part of the agent\'s identifier before "@" (bob-2).'),
            'token_id' => Schema::string('Id of the access, as create_agent_token gave it.'),
            'password' => Schema::string('Your password, as the fresh confirmation.'),
        ], ['agent', 'token_id', 'password']);
    }

    public function handle(User $actor, array $arguments): ToolResult
    {
        $input = $this->validate($arguments, [
            'agent' => ['required', 'string', 'max:80'],
            'token_id' => ['required', 'string', 'max:20'],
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
            $token = app(AgentAccess::class)->revoke($actor, $agent, $input['token_id']);
        } catch (ValidationException $refused) {
            return ToolResult::error($refused->getMessage());
        }

        return ToolResult::json(['revoked' => $token !== null]);
    }
}
