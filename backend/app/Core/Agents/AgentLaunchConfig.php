<?php

namespace App\Core\Agents;

use App\Models\Project;
use App\Models\User;

/**
 * What the launch command needs (Auftrag 76 E, Auftrag 79): every agent the person manages with its persona and shared
 * rules as Markdown, its projects (only those the person sees) and the address of the MCP server. Never a token, of
 * nobody: accesses are made by their own mutation and go straight into the keychain.
 */
final class AgentLaunchConfig
{
    /**
     * @return array{mcpUrl: string, sharedRules: string, agents: list<array<string, mixed>>}
     */
    public static function for(User $viewer): array
    {
        $rules = AgentSharedRules::current();

        $agents = AgentDirectory::all($viewer)->map(function (User $agent) use ($rules): array {
            $profile = $agent->agentProfile;

            return [
                'id' => (string) $agent->getKey(),
                'name' => $agent->name,
                'identifier' => $agent->email,
                'slug' => self::slug($agent->email),
                'isActive' => ! $agent->isDeactivated(),
                'hasProfile' => $profile !== null,
                'roleLabel' => $profile?->role_label,
                'templateName' => $profile?->template?->name,
                'defaultModel' => $profile->default_model ?? ShippedAgentTemplates::defaultModel(),
                'tool' => $profile->tool ?? ShippedAgentTemplates::DEFAULT_TOOL,
                'instructions' => AgentInstructions::toMarkdown($profile?->instructions),
                'startPrompt' => AgentSharedRules::startPromptFor($agent->name, $profile?->start_prompt, $rules['startPrompt']),
                'projects' => $agent->projects->map(fn (Project $project): array => ['id' => (string) $project->getKey(), 'name' => $project->name])->values()->all(),
            ];
        })->values()->all();

        return [
            'mcpUrl' => self::mcpUrl(),
            'sharedRules' => AgentInstructions::toMarkdown($rules['instructions']),
            'agents' => $agents,
        ];
    }

    /** The part of the identifier before "@": the name of the agent in the launch command (bob-2). */
    public static function slug(string $identifier): string
    {
        return strstr($identifier, '@', true) ?: $identifier;
    }

    /** The MCP server of this installation (routes/ai.php). */
    public static function mcpUrl(): string
    {
        return rtrim((string) config('app.url'), '/').'/mcp';
    }
}
