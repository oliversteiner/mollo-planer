<?php

namespace App\Core\Translation;

/**
 * What locale:translate wrote, in config/translations/<code>.json: per text a hash of its source and one of the draft. So it
 * is known which drafts are outdated, and which texts a person changed or wrote: those are never overwritten.
 */
final class DraftLedger
{
    /** @var array<string, array<string, array{source: string, text: string}>> */
    private array $entries;

    public function __construct(private readonly string $path)
    {
        $this->entries = is_file($path) ? json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR) : [];
    }

    /** The text is still the draft as it was written. */
    public function isDraft(string $file, string $key, string $text): bool
    {
        return ($this->entries[$file][$key]['text'] ?? null) === self::hash($text);
    }

    /** The source changed since the draft was written. */
    public function isOutdated(string $file, string $key, string $source): bool
    {
        return isset($this->entries[$file][$key]) && $this->entries[$file][$key]['source'] !== self::hash($source);
    }

    public function record(string $file, string $key, string $source, string $text): void
    {
        $this->entries[$file][$key] = ['source' => self::hash($source), 'text' => self::hash($text)];
    }

    public function save(): void
    {
        if (! is_dir(dirname($this->path))) {
            mkdir(dirname($this->path), 0755, true);
        }

        ksort($this->entries);
        file_put_contents($this->path, TranslationWriter::json($this->entries));
    }

    private static function hash(string $text): string
    {
        return substr(hash('sha256', $text), 0, 16);
    }
}
