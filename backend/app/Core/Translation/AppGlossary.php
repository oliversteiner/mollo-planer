<?php

namespace App\Core\Translation;

/**
 * The glossary of the app, docs/glossary.md: per term a table with one row per language, "| DE | term | meaning | do not
 * use |". Only read; a file of another form counts as none.
 */
final readonly class AppGlossary
{
    /** @param list<array<string, array{term: string, avoid: list<string>}>> $terms per term by language, "de" */
    private function __construct(public array $terms) {}

    /** Null when the file is missing or has no table of this form. */
    public static function fromFile(string $path): ?self
    {
        $terms = [];
        $rows = [];

        foreach (is_file($path) ? preg_split('/\R/', (string) file_get_contents($path)) ?: [] : [] as $line) {
            if (preg_match('/^\|\s*([A-Z]{2,3})\s*\|(.+)\|(.*)\|([^|]*)\|\s*$/', $line, $cells) === 1) {
                $rows[strtolower($cells[1])] = ['term' => self::plain($cells[2]), 'avoid' => self::words($cells[4])];
            } elseif ($rows !== []) {
                $terms[] = $rows;
                $rows = [];
            }
        }

        $terms = $rows === [] ? $terms : [...$terms, $rows];

        return $terms === [] ? null : new self($terms);
    }

    /**
     * The words a language does not use, each with the term to take.
     *
     * @return array<string, string>
     */
    public function avoided(string $locale): array
    {
        $avoided = [];

        foreach ($this->terms as $term) {
            foreach ($term[$locale]['avoid'] ?? [] as $word) {
                $avoided[$word] = $term[$locale]['term'];
            }
        }

        return $avoided;
    }

    /** @return list<string> */
    private static function words(string $cell): array
    {
        $words = array_map(self::plain(...), preg_split('/[,;]/', (string) preg_replace('/\([^)]*\)/', '', $cell)) ?: []);

        return array_values(array_filter($words, fn (string $word): bool => preg_match('/\p{L}/u', $word) === 1));
    }

    private static function plain(string $cell): string
    {
        return trim($cell, " \t*_`«»\"„“”");
    }
}
