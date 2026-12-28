<?php

namespace App\Core\Translation;

use Illuminate\Translation\FileLoader;

/**
 * An empty text counts as missing: locale:add makes the files of a new language with empty texts, and those show the text of
 * the source language, not nothing.
 */
class FilledTextsLoader extends FileLoader
{
    /**
     * @param  string  $locale
     * @param  string  $group
     * @param  string|null  $namespace
     * @return array<array-key, mixed>
     */
    public function load($locale, $group, $namespace = null)
    {
        return self::filled(parent::load($locale, $group, $namespace));
    }

    /**
     * @param  array<array-key, mixed>  $texts
     * @return array<array-key, mixed>
     */
    private static function filled(array $texts): array
    {
        $filled = array_map(fn (mixed $text): mixed => is_array($text) ? self::filled($text) : $text, $texts);

        return array_filter($filled, fn (mixed $text, string|int $key): bool => $text !== '' && ($text !== [] || $texts[$key] === []), ARRAY_FILTER_USE_BOTH);
    }
}
