<?php

namespace App\Core\Translation;

/**
 * The rules for the keys of the translations. One set of rules: the tests and every other check use this class.
 */
final class KeyRules
{
    /**
     * English words that a translation uses too, while no English text happens to contain them.
     *
     * @var list<string>
     */
    private const array ENGLISH_WORDS = ['alt', 'builds'];

    /**
     * Keys of the source that the translation does not have.
     *
     * @param  array<string, array<string, string>>  $source
     * @param  array<string, array<string, string>>  $translation
     * @return list<string> "<file>: <key>"
     */
    public static function missing(array $source, array $translation): array
    {
        $missing = [];

        foreach ($source as $file => $texts) {
            foreach (array_keys(array_diff_key($texts, $translation[$file] ?? [])) as $key) {
                $missing[] = "{$file}: {$key}";
            }
        }

        return $missing;
    }

    /**
     * Keys with a word that is not English: the word stands in a text of a translation and in no text of the source, so
     * nobody has to keep a list of foreign words. Names in capitals are values of the API (MITGLIED) and keep their name.
     *
     * @param  array<string, array<string, string>>  $source
     * @param  list<array<string, array<string, string>>>  $translations
     * @return list<string> "<file>: <key> (<word>)"
     */
    public static function foreign(array $source, array $translations): array
    {
        $english = self::wordsOfTexts([$source]) + array_fill_keys(self::ENGLISH_WORDS, true);
        $foreign = array_diff_key(self::wordsOfTexts($translations), $english);
        $found = [];

        foreach ($source as $file => $texts) {
            foreach (array_keys($texts) as $key) {
                foreach (self::wordsOfKey((string) $key) as $word) {
                    if (isset($foreign[$word]) || preg_match('/[^\x00-\x7F]/', $word) === 1) {
                        $found[] = "{$file}: {$key} ({$word})";
                    }
                }
            }
        }

        return $found;
    }

    /**
     * @return list<string>
     */
    private static function wordsOfKey(string $key): array
    {
        $words = [];

        foreach (preg_split('/[^\p{L}]+/u', $key, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $part) {
            if (mb_strlen($part) > 1 && mb_strtoupper($part) === $part) {
                continue;
            }

            foreach (preg_split('/(?<=\p{Ll})(?=\p{Lu})/u', $part) ?: [] as $word) {
                $words[] = mb_strtolower($word);
            }
        }

        return $words;
    }

    /**
     * @param  list<array<string, array<string, string>>>  $languages
     * @return array<string, true>
     */
    private static function wordsOfTexts(array $languages): array
    {
        $words = [];

        foreach ($languages as $files) {
            foreach ($files as $texts) {
                foreach ($texts as $text) {
                    foreach (preg_split('/[^\p{L}]+/u', mb_strtolower($text), -1, PREG_SPLIT_NO_EMPTY) ?: [] as $word) {
                        $words[$word] = true;
                    }
                }
            }
        }

        return $words;
    }
}
