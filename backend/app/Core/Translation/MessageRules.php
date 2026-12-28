<?php

namespace App\Core\Translation;

/**
 * The rules for one text and its translation. Backend texts are those of Laravel (":name", "one|many", "{0} none|[1,*] some"),
 * frontend texts those of vue-i18n ("{name}", "one | many") and ICU ("{count, plural, …}").
 */
final class MessageRules
{
    /**
     * Number of plural forms by language, from the plural rules of CLDR (cardinal numbers).
     *
     * @var array<string, int>
     */
    private const array PLURAL_FORMS = [
        'ja' => 1, 'ko' => 1, 'th' => 1, 'vi' => 1, 'zh' => 1,
        'bg' => 2, 'da' => 2, 'de' => 2, 'el' => 2, 'en' => 2, 'et' => 2, 'fi' => 2, 'hu' => 2, 'nb' => 2, 'nl' => 2, 'rm' => 2, 'sq' => 2, 'sv' => 2, 'tr' => 2,
        'ca' => 3, 'es' => 3, 'fr' => 3, 'hr' => 3, 'it' => 3, 'pt' => 3, 'ro' => 3, 'sr' => 3,
        'cs' => 4, 'he' => 3, 'lt' => 4, 'pl' => 4, 'ru' => 4, 'sk' => 4, 'sl' => 4, 'uk' => 4,
        'ar' => 6,
    ];

    /** A translation this many characters longer than 150 % of its source may break a button or the layout. */
    private const int LONGER_BY = 10;

    /** Null when the language is not on the list. */
    public static function pluralForms(string $locale): ?int
    {
        return self::PLURAL_FORMS[strtolower(explode('-', $locale)[0])] ?? null;
    }

    /**
     * The placeholders of a text, each once, sorted.
     *
     * @return list<string>
     */
    public static function placeholders(string $text, bool $backend): array
    {
        if ($backend) {
            preg_match_all('/(?<![\w:]):([a-zA-Z_]+)/', $text, $matches);
            $names = array_map(strtolower(...), $matches[1]);
        } else {
            $names = array_map(fn (string $block): string => self::nameOf($block), self::blocks($text));
            preg_match_all('/@(?:\.\w+)?:\(?([\w.]+)/', $text, $links);
            $names = [...array_filter($names, fn (string $name): bool => $name !== ''), ...array_map(fn (string $key): string => '@:'.$key, $links[1])];
        }

        $names = array_values(array_unique($names));
        sort($names);

        return $names;
    }

    /**
     * What is wrong with the plural forms of a translation, or null.
     */
    public static function pluralProblem(string $source, string $translation, string $sourceLocale, string $locale, bool $backend): ?string
    {
        $forms = self::pluralForms($locale);
        $sourceForms = self::pluralForms($sourceLocale);

        if (! $backend && self::hasIcuPlural($source)) {
            return self::hasIcuPlural($translation) ? null : 'no plural';
        }

        $from = self::parts($source, $backend);
        $to = self::parts($translation, $backend);

        if (count($from) < 2) {
            return count($to) < 2 ? null : 'plural forms without one in the source';
        }

        $conditions = $backend ? array_map(self::condition(...), $from) : [];

        if (array_filter($conditions) !== []) {
            // The numbers are written out ({0}, [2,*]): the translation must cover the same.
            return array_map(self::condition(...), $to) === $conditions ? null : implode(' ', $conditions);
        }

        if ($forms === null || $sourceForms === null) {
            return null;
        }

        // A form more than the language has is one of its own for zero.
        $expected = $forms + count($from) - $sourceForms;

        return count($to) === $expected ? null : count($to).' of '.$expected;
    }

    /** The same text in both languages: right for names, numbers and single words, a hint in a sentence. */
    public static function isUntranslated(string $source, string $translation): bool
    {
        if ($source !== $translation) {
            return false;
        }

        $words = preg_split('/[^\p{L}\']+/u', (string) preg_replace('/\{[^}]*\}|:\w+|https?:\S+|\S+@\S+/', ' ', $source), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        return count($words) > 1 && array_filter(array_slice($words, 1), fn (string $word): bool => mb_strtolower($word) === $word) !== [];
    }

    /** Of a text with plural forms the longest form counts: only one is shown. */
    public static function isMuchLonger(string $source, string $translation): bool
    {
        [$from, $to] = array_map(fn (string $text): int => max(array_map(mb_strlen(...), explode('|', $text))), [$source, $translation]);

        return $to > 1.5 * $from && $to - $from >= self::LONGER_BY;
    }

    /** @return list<string> */
    private static function parts(string $text, bool $backend): array
    {
        return $backend ? explode('|', $text) : (preg_split('/\s\|\s/', $text) ?: []);
    }

    private static function condition(string $part): string
    {
        return preg_match('/^\s*(\{[^}]*\}|[\[\]][^\[\]]*[\[\]])/', $part, $match) === 1 ? $match[1] : '';
    }

    private static function hasIcuPlural(string $text): bool
    {
        return preg_match('/\{\s*\w+\s*,\s*(plural|selectordinal)\s*,/', $text) === 1;
    }

    /**
     * The outermost {…} of a text, without the braces.
     *
     * @return list<string>
     */
    private static function blocks(string $text): array
    {
        $blocks = [];
        $depth = 0;
        $start = 0;

        for ($i = 0, $length = strlen($text); $i < $length; $i++) {
            if ($text[$i] === '{' && $depth++ === 0) {
                $start = $i + 1;
            } elseif ($text[$i] === '}' && $depth > 0 && --$depth === 0) {
                $blocks[] = substr($text, $start, $i - $start);
            }
        }

        return $blocks;
    }

    /** "count, plural, …" → "count, plural"; a literal like {'@'} has none. */
    private static function nameOf(string $block): string
    {
        $parts = array_map(trim(...), explode(',', $block, 3));

        return str_starts_with($parts[0], "'") ? '' : $parts[0].(isset($parts[1]) ? ', '.$parts[1] : '');
    }
}
