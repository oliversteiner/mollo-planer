<?php

namespace App\Core\Agents;

use App\Core\LocaleCode;
use App\Core\Locales;

/**
 * The built-in templates of agents (Auftrag 76 A): coordinator, coder, ux, docs (config/agents.php). Their shipped text is in
 * lang/{de,en}/agents.php, not in the table, so a changed template can be told apart (isModified) and reset. sync() runs at
 * every installation and deployment (agents:sync-templates, DatabaseSeeder): it creates what is missing, by key, in the
 * standard language of the installation, and never overwrites a template that exists.
 */
final class ShippedAgentTemplates
{
    public const DEFAULT_TOOL = 'claude_code';

    /**
     * @return list<string>
     */
    public static function keys(): array
    {
        return array_keys((array) config('agents.templates'));
    }

    /**
     * Creates the built-in templates that are missing.
     *
     * @return list<string> the keys created now
     */
    public static function sync(): array
    {
        $created = [];
        $locale = self::installationLocale();

        foreach (self::keys() as $sort => $key) {
            if (AgentTemplate::query()->where('key', $key)->exists()) {
                continue;
            }

            $template = new AgentTemplate(self::attributes($key, $locale) + ['sort' => $sort]);
            $template->forceFill(['key' => $key, 'is_builtin' => true, 'locale' => $locale])->save();
            $created[] = $key;
        }

        return $created;
    }

    /**
     * The shipped values of one template, in one language.
     *
     * @return array{name: string, role_label: string, description: string, instructions: array<string, mixed>|null, default_model: string, tool: string}
     */
    public static function attributes(string $key, ?string $locale = null): array
    {
        $locale ??= self::installationLocale();
        $text = fn (string $field): string => (string) __("agents.templates.shipped.{$key}.{$field}", [], $locale);

        return [
            'name' => $text('name'),
            'role_label' => $text('role'),
            'description' => $text('description'),
            'instructions' => AgentInstructions::fromMarkdown($text('instructions')),
            'default_model' => (string) config("agents.templates.{$key}.default_model", self::defaultModel()),
            'tool' => self::DEFAULT_TOOL,
        ];
    }

    /**
     * A built-in template whose name, role, description, instructions or model differ from the shipped ones. Own
     * templates are never "modified".
     */
    public static function isModified(AgentTemplate $template): bool
    {
        if (! $template->is_builtin || $template->key === null || ! in_array($template->key, self::keys(), true)) {
            return false;
        }

        $shipped = self::attributes($template->key, $template->locale);

        return $template->name !== $shipped['name']
            || $template->role_label !== $shipped['role_label']
            || $template->description !== $shipped['description']
            || $template->default_model !== $shipped['default_model']
            || AgentInstructions::normalize($template->instructions) != AgentInstructions::normalize($shipped['instructions']);
    }

    /**
     * Puts the shipped values back (in the language the template was written in).
     *
     * @throws AgentRefusal when the template is not a built-in one
     */
    public static function reset(AgentTemplate $template): AgentTemplate
    {
        if (! $template->is_builtin || $template->key === null || ! in_array($template->key, self::keys(), true)) {
            throw new AgentRefusal(AgentRefusal::TEMPLATE_NOT_BUILTIN);
        }

        $template->fill(self::attributes($template->key, $template->locale))->save();

        return $template;
    }

    /** The first model of the list (config/agents.php). */
    public static function defaultModel(): string
    {
        return (string) (config('agents.models')[0] ?? 'sonnet');
    }

    /** The standard language of the installation (APP_LOCALE); English for a language the app has no texts in. */
    public static function installationLocale(): string
    {
        return LocaleCode::tryFrom((string) config('app.default_locale'))->value ?? app(Locales::class)->source()->code;
    }
}
