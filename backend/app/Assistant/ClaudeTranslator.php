<?php

namespace App\Assistant;

use App\Core\LocaleEntry;
use App\Core\Translation\AppGlossary;
use App\Core\Translation\MessageRules;
use App\Core\Translation\TextTranslator;

/**
 * Drafts translations with the Claude API (locale:translate). Sent are the texts of the interface, the name of their file and
 * the terms of the glossary; no data of the app and no note.
 */
final readonly class ClaudeTranslator implements TextTranslator
{
    public function __construct(private ClaudeClient $claude) {}

    /** @throws AssistantError */
    public function translate(array $texts, LocaleEntry $source, LocaleEntry $target, string $file, ?AppGlossary $glossary): array
    {
        $rows = array_map(fn (string $key, string $text): array => ['key' => $key, 'text' => $text], array_keys($texts), $texts);
        $answer = $this->claude->ask(
            self::instructions($source, $target, $glossary),
            [['role' => 'user', 'content' => "File: {$file}\n".json_encode($rows, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)]],
            self::schema(),
        );
        $drafts = [];

        foreach ((array) ($answer['texts'] ?? []) as $row) {
            if (is_array($row) && is_string($row['key'] ?? null) && is_string($row['text'] ?? null) && isset($texts[$row['key']])) {
                $drafts[$row['key']] = $row['text'];
            }
        }

        return $drafts;
    }

    private static function instructions(LocaleEntry $source, LocaleEntry $target, ?AppGlossary $glossary): string
    {
        $forms = MessageRules::pluralForms($target->code);
        $lines = [
            "You translate the texts of a web app for planning projects from {$source->name} ({$source->region}) to {$target->name} ({$target->region}).",
            'Give every key back with its translation, nothing else. Short and plain, as the labels, messages and mails of an app are written there.',
            'Keep every placeholder as it is: :name, {name}, {count, plural, …}, {\'@\'}, @:key. Keep Markdown, links and names of products.',
            'Parts separated by | are plural forms. '.($forms === null ? 'Use the forms of the language.' : "The language has {$forms} forms, in the order of CLDR (one, few, many, other, as far as it has them); a form of its own for zero stays in front. Parts with numbers in front ({0}, [2,*]) stay as many as they are."),
        ];

        foreach ($glossary->terms ?? [] as $term) {
            if (isset($term[$source->code], $term[$target->code])) {
                $avoid = $term[$target->code]['avoid'];
                $lines[] = "Term: {$term[$source->code]['term']} = {$term[$target->code]['term']}".($avoid === [] ? '' : ' (not: '.implode(', ', $avoid).')');
            }
        }

        return implode("\n", $lines);
    }

    /** @return array<string, mixed> */
    private static function schema(): array
    {
        $text = ['type' => 'string'];

        return [
            'type' => 'object',
            'additionalProperties' => false,
            'required' => ['texts'],
            'properties' => ['texts' => [
                'type' => 'array',
                'items' => ['type' => 'object', 'additionalProperties' => false, 'required' => ['key', 'text'], 'properties' => ['key' => $text, 'text' => $text]],
            ]],
        ];
    }
}
