<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * Every PHP language file under backend/lang/de and backend/lang/en must
 * define the same keys so neither locale silently falls back or renders
 * a raw translation key.
 */
class LangFilesAgreementTest extends TestCase
{
    /** @var list<string> */
    private const array LOCALES = ['de', 'en'];

    /**
     * Known gaps between backend/lang/de and backend/lang/en.
     *
     * Keyed by "<missing-locale>/<file.php>":
     * - '*' means the entire file is missing in that locale.
     * - A list of dot-notation keys lists the individual keys missing in that locale.
     *
     * @var array<string, string|list<string>>
     */
    private const array KNOWN_GAPS = [
        // Laravel ships the English auth messages itself.
        'en/auth.php' => '*',

        // lang/en/validation.php only defines app-specific rules (password_too_long);
        // the standard validation rules come from Laravel's English file, and the
        // app-specific attribute names are only defined in German so far.
        'en/validation.php' => [
            'array',
            'attributes.avatar',
            'attributes.email',
            'attributes.input.email',
            'attributes.input.name',
            'attributes.input.title',
            'attributes.name',
            'attributes.password',
            'attributes.title',
            'boolean',
            'confirmed',
            'current_password',
            'date',
            'dimensions',
            'email',
            'exists',
            'extensions',
            'file',
            'in',
            'integer',
            'max.array',
            'max.file',
            'max.numeric',
            'max.string',
            'mimes',
            'min.array',
            'min.file',
            'min.numeric',
            'min.string',
            'numeric',
            'password.letters',
            'password.mixed',
            'password.numbers',
            'password.symbols',
            'password.uncompromised',
            'required',
            'string',
            'unique',
            'uploaded',
        ],
    ];

    public function test_german_and_english_lang_files_have_the_same_keys(): void
    {
        ['unexpected_missing' => $unexpectedMissing] = $this->analyzeLanguageFiles();

        $this->assertEmpty(
            $unexpectedMissing,
            "Missing translation keys:\n".implode("\n", $unexpectedMissing),
        );
    }

    public function test_known_gaps_contains_no_obsolete_entries(): void
    {
        ['stale_known_gaps' => $staleKnownGaps] = $this->analyzeLanguageFiles();

        $this->assertEmpty(
            $staleKnownGaps,
            "Obsolete entries in KNOWN_GAPS (remove them):\n".implode("\n", $staleKnownGaps),
        );
    }

    /**
     * Compare all backend/lang/de/*.php and backend/lang/en/*.php files.
     *
     * @return array{unexpected_missing: list<string>, stale_known_gaps: list<string>}
     */
    private function analyzeLanguageFiles(): array
    {
        $langDir = dirname(__DIR__, 2).'/lang';

        $filesByLocale = [];
        $allFiles = [];

        foreach (self::LOCALES as $locale) {
            $paths = glob($langDir.'/'.$locale.'/*.php') ?: [];
            sort($paths);

            foreach ($paths as $path) {
                $file = basename($path);
                $filesByLocale[$locale][$file] = $path;
                $allFiles[$file] = true;
            }
        }

        $fileNames = array_keys($allFiles);
        sort($fileNames);

        $this->assertNotEmpty($fileNames, 'No PHP language files found in backend/lang.');

        $keysByLocaleAndFile = [];
        foreach (self::LOCALES as $locale) {
            foreach ($fileNames as $file) {
                if (! isset($filesByLocale[$locale][$file])) {
                    $keysByLocaleAndFile[$locale][$file] = null;

                    continue;
                }

                $data = require $filesByLocale[$locale][$file];
                $this->assertIsArray($data, "lang/{$locale}/{$file} must return an array.");
                $keysByLocaleAndFile[$locale][$file] = self::flattenKeys($data);
            }
        }

        $unexpectedMissing = [];
        $usedKnownGaps = [];

        foreach ($fileNames as $file) {
            foreach (self::LOCALES as $locale) {
                $otherLocale = $locale === 'de' ? 'en' : 'de';
                $targetKeys = $keysByLocaleAndFile[$locale][$file];
                $otherKeys = $keysByLocaleAndFile[$otherLocale][$file];

                if ($otherKeys === null) {
                    continue;
                }

                $gapId = "{$locale}/{$file}";
                $knownGap = self::KNOWN_GAPS[$gapId] ?? null;

                if ($targetKeys === null) {
                    if ($knownGap === '*') {
                        $usedKnownGaps[$gapId] = '*';

                        continue;
                    }

                    $knownKeys = is_array($knownGap) ? array_flip($knownGap) : [];

                    foreach ($otherKeys as $key) {
                        if (isset($knownKeys[$key])) {
                            $usedKnownGaps[$gapId][$key] = true;

                            continue;
                        }

                        $unexpectedMissing[] = "lang/{$locale}/{$file}: {$key} (missing in {$locale}; file missing)";
                    }

                    continue;
                }

                $missingKeys = array_values(array_diff($otherKeys, $targetKeys));
                sort($missingKeys);

                $knownKeys = is_array($knownGap) ? array_flip($knownGap) : [];

                foreach ($missingKeys as $key) {
                    if (isset($knownKeys[$key])) {
                        $usedKnownGaps[$gapId][$key] = true;

                        continue;
                    }

                    $unexpectedMissing[] = "lang/{$locale}/{$file}: {$key} (missing in {$locale})";
                }
            }
        }

        $staleKnownGaps = [];
        foreach (self::KNOWN_GAPS as $gapId => $entry) {
            if ($entry === '*') {
                if (($usedKnownGaps[$gapId] ?? null) !== '*') {
                    $staleKnownGaps[] = "lang/{$gapId}: * (file no longer missing)";
                }

                continue;
            }

            foreach ($entry as $key) {
                if (! isset($usedKnownGaps[$gapId][$key])) {
                    $staleKnownGaps[] = "lang/{$gapId}: {$key} (key no longer missing)";
                }
            }
        }

        return [
            'unexpected_missing' => $unexpectedMissing,
            'stale_known_gaps' => $staleKnownGaps,
        ];
    }

    /**
     * Flatten nested translation arrays using dot notation.
     *
     * @param  array<mixed>  $data
     * @return list<string>
     */
    private static function flattenKeys(array $data, string $prefix = ''): array
    {
        $keys = [];

        foreach ($data as $key => $value) {
            $fullKey = $prefix === '' ? (string) $key : $prefix.'.'.$key;

            if (is_array($value) && $value !== []) {
                array_push($keys, ...self::flattenKeys($value, $fullKey));
            } else {
                $keys[] = $fullKey;
            }
        }

        sort($keys);

        return $keys;
    }
}
