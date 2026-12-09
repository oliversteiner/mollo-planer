<?php

namespace App\Core\Agents;

use App\Models\AppSetting;
use App\Models\User;
use Carbon\CarbonInterface;

/**
 * The shared rules of all agents of the installation (Auftrag 76 A, docs/ux-agenten.md 9): instructions every agent gets
 * at launch before its persona, and the default opening line ({name} is replaced by the agent's name). A setting of the
 * installation (app_settings). Until somebody saves them, the shipped text applies (lang/{de,en}/agents.php), so the
 * page never shows an empty state.
 */
final class AgentSharedRules
{
    private const KEY = 'agent_shared_rules';

    /**
     * @return array{instructions: array<string, mixed>|null, startPrompt: string, updatedAt: CarbonInterface|null, updatedBy: User|null}
     */
    public static function current(): array
    {
        $row = AppSetting::query()->where('key', self::KEY)->first();
        $value = is_array($row?->value) ? $row->value : null;

        if ($value === null) {
            $locale = ShippedAgentTemplates::installationLocale();

            return [
                'instructions' => AgentInstructions::fromMarkdown((string) __('agents.shared_rules.instructions', [], $locale)),
                'startPrompt' => self::shippedStartPrompt(),
                'updatedAt' => null,
                'updatedBy' => null,
            ];
        }

        $startPrompt = trim((string) ($value['startPrompt'] ?? ''));

        return [
            'instructions' => is_array($value['instructions'] ?? null) ? $value['instructions'] : null,
            'startPrompt' => $startPrompt === '' ? self::shippedStartPrompt() : $startPrompt,
            'updatedAt' => $row->updated_at,
            'updatedBy' => is_int($value['updatedBy'] ?? null) ? User::query()->find($value['updatedBy']) : null,
        ];
    }

    /**
     * @param  array<string, mixed>|null  $instructions  a valid document (AgentInstructionsRule)
     */
    public static function update(?array $instructions, ?string $startPrompt, User $by): void
    {
        AppSetting::query()->updateOrCreate(['key' => self::KEY], ['value' => [
            'instructions' => AgentInstructions::normalize($instructions),
            'startPrompt' => trim((string) $startPrompt),
            'updatedBy' => $by->getKey(),
        ]]);
    }

    /** The opening line of one agent: its own, otherwise the default of the shared rules, with {name} filled in. */
    public static function startPromptFor(string $name, ?string $own, ?string $default = null): string
    {
        $line = trim((string) $own) !== '' ? (string) $own : ($default ?? self::current()['startPrompt']);

        return str_replace('{name}', $name, $line);
    }

    private static function shippedStartPrompt(): string
    {
        return (string) __('agents.shared_rules.start_prompt', [], ShippedAgentTemplates::installationLocale());
    }
}
