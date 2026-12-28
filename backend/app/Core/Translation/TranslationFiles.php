<?php

namespace App\Core\Translation;

/**
 * The texts of the interface of one language: the PHP files of the backend, the JSON file of the frontend and those of
 * its layers. English is the source (Auftrag 132), every other language is a translation of it.
 *
 * lang/<locale>.json is not part of it: its keys are the English sentences of the packages, so the source has no such file.
 */
final readonly class TranslationFiles
{
    /** @param string $root The folder of the repository, with backend/ and frontend/ in it. */
    public function __construct(private string $root) {}

    /**
     * The texts by file, then by key. The name of a file is its path with * for the language, the same for all languages.
     *
     * @return array<string, array<string, string>>
     */
    public function texts(string $locale): array
    {
        $texts = [];

        foreach ($this->files($locale) as $name => $path) {
            $data = str_ends_with($path, '.php')
                ? require $path
                : json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);

            $texts[$name] = self::flatten($data);
        }

        return $texts;
    }

    /**
     * @return array<string, string> Name of the file => path
     */
    public function files(string $locale): array
    {
        $patterns = [
            "backend/lang/{$locale}/*.php",
            "frontend/i18n/locales/{$locale}.json",
            "frontend/layers/*/i18n/locales/{$locale}.json",
        ];
        $files = [];

        foreach ($patterns as $pattern) {
            foreach (glob($this->root.'/'.$pattern) ?: [] as $path) {
                $name = substr($path, strlen($this->root) + 1);
                $name = (string) preg_replace('#(lang/|locales/)'.preg_quote($locale, '#').'(/|\.)#', '$1*$2', $name);
                $files[$name] = $path;
            }
        }

        ksort($files);

        return $files;
    }

    /**
     * Nested texts with their keys in dot notation.
     *
     * @param  array<array-key, mixed>  $data
     * @return array<string, string>
     */
    public static function flatten(array $data, string $prefix = ''): array
    {
        $texts = [];

        foreach ($data as $key => $value) {
            if (is_array($value)) {
                $texts += self::flatten($value, "{$prefix}{$key}.");
            } else {
                $texts["{$prefix}{$key}"] = (string) $value;
            }
        }

        return $texts;
    }
}
