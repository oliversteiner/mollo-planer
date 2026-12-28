<?php

namespace App\Core;

use RuntimeException;
use ValueError;

/**
 * The languages of the app: config/locales.json at the root of the repository, one list for the backend, the frontend and
 * the manual (Auftrag 164). A new language is a new entry, not new code.
 */
final readonly class Locales
{
    /** A language, with its script and its country where it needs them: "de", "pt-BR", "zh-Hant". */
    private const string CODE = '/^[a-z]{2,3}(-[A-Z][a-z]{3})?(-([A-Z]{2}|\d{3}))?$/';

    /** @var array<string, LocaleEntry> by code, in the order of the list */
    private array $entries;

    private string $default;

    private string $source;

    /**
     * @param  array<string, mixed>  $list  The content of config/locales.json
     *
     * @throws RuntimeException when the list is not usable
     */
    public function __construct(array $list)
    {
        $entries = [];

        foreach ((array) ($list['locales'] ?? []) as $index => $row) {
            $entry = self::entry((array) $row, (string) $index);

            if (isset($entries[$entry->code])) {
                throw new RuntimeException("config/locales.json: \"{$entry->code}\" is listed twice.");
            }

            $entries[$entry->code] = $entry;
        }

        foreach (['default', 'source'] as $role) {
            $code = $list[$role] ?? null;

            if (! is_string($code) || ! ($entries[$code] ?? null)?->isAvailable()) {
                throw new RuntimeException("config/locales.json: \"{$role}\" must name a language of the interface that is no draft.");
            }
        }

        $this->entries = $entries;
        $this->default = $list['default'];
        $this->source = $list['source'];
    }

    /** @throws RuntimeException when the file is missing or not usable */
    public static function fromFile(string $path): self
    {
        $list = is_file($path) ? json_decode((string) file_get_contents($path), true) : null;

        if (! is_array($list)) {
            throw new RuntimeException('config/locales.json is missing or is no JSON.');
        }

        return new self($list);
    }

    /** @return list<LocaleEntry> */
    public function all(): array
    {
        return array_values($this->entries);
    }

    /**
     * The languages of the interface, drafts included.
     *
     * @return list<LocaleEntry>
     */
    public function ui(): array
    {
        return array_values(array_filter($this->entries, fn (LocaleEntry $entry): bool => $entry->ui));
    }

    /**
     * The codes people may choose, in the order of the list.
     *
     * @return list<string>
     */
    public function availableCodes(): array
    {
        return array_keys(array_filter($this->entries, fn (LocaleEntry $entry): bool => $entry->isAvailable()));
    }

    public function find(string $code): ?LocaleEntry
    {
        return $this->entries[$code] ?? null;
    }

    /** The language without a choice of the person. */
    public function default(): LocaleEntry
    {
        return $this->entries[$this->default];
    }

    /** The language the texts are written in; every missing translation shows its text. */
    public function source(): LocaleEntry
    {
        return $this->entries[$this->source];
    }

    public function isAvailable(string $code): bool
    {
        return $this->find($code)?->isAvailable() ?? false;
    }

    public static function isCode(string $code): bool
    {
        return preg_match(self::CODE, $code) === 1;
    }

    /** @param array<array-key, mixed> $row */
    private static function entry(array $row, string $index): LocaleEntry
    {
        $where = 'config/locales.json: locales.'.$index;

        foreach (['code', 'region', 'name', 'direction', 'status', 'platform'] as $field) {
            if (! is_string($row[$field] ?? null) || $row[$field] === '') {
                throw new RuntimeException("{$where}.{$field} is missing.");
            }
        }
        foreach (['code', 'region'] as $field) {
            if (! self::isCode($row[$field])) {
                throw new RuntimeException("{$where}.{$field} is no language code (BCP 47).");
            }
        }
        if (! in_array($row['direction'], ['ltr', 'rtl'], true)) {
            throw new RuntimeException("{$where}.direction must be ltr or rtl.");
        }
        if (! is_bool($row['ui'] ?? null)) {
            throw new RuntimeException("{$where}.ui must be true or false.");
        }

        try {
            $status = LocaleStatus::from($row['status']);
        } catch (ValueError) {
            throw new RuntimeException("{$where}.status must be draft, beta or stable.");
        }

        return new LocaleEntry($row['code'], $row['region'], $row['name'], $row['direction'], $status, $row['platform'], $row['ui']);
    }
}
