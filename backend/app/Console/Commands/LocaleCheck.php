<?php

namespace App\Console\Commands;

use App\Core\LocaleEntry;
use App\Core\Locales;
use App\Core\Translation\Finding;
use App\Core\Translation\LocaleChecker;
use App\Core\Translation\Severity;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Checks the texts of the languages against the English source (docs/languages.md). Ends with 0 without findings, 1 with
 * errors and 2 with warnings only.
 */
#[Signature('locale:check
    {code? : Only this language of config/locales.json}
    {--format=text : text or json}')]
#[Description('Check the translations against the English source')]
class LocaleCheck extends Command
{
    private const int WARNINGS = 2;

    public function handle(LocaleChecker $checker, Locales $locales): int
    {
        $code = $this->argument('code');
        $entries = $code === null ? $locales->all() : array_filter([$locales->find((string) $code)]);

        if ($entries === [] || ! in_array($this->option('format'), ['text', 'json'], true)) {
            $this->components->error($entries === []
                ? __('console.locale_check.unknown', ['code' => $code])
                : __('console.locale_check.format'));

            return self::FAILURE;
        }

        $found = [];

        foreach ($entries as $entry) {
            $found[$entry->code] = $checker->check($entry);
        }

        $this->option('format') === 'json' ? $this->json($entries, $found, $checker) : $this->text($entries, $found, $checker);

        return self::exitCode(array_merge(...array_values($found)));
    }

    /** @param list<Finding> $found */
    public static function exitCode(array $found): int
    {
        $ranks = array_map(fn (Finding $finding): int => $finding->severity->rank(), $found);

        return match ($ranks === [] ? 0 : max($ranks)) {
            Severity::ERROR->rank() => self::FAILURE,
            Severity::WARNING->rank() => self::WARNINGS,
            default => self::SUCCESS,
        };
    }

    /**
     * @param  array<int, LocaleEntry>  $entries
     * @param  array<string, list<Finding>>  $found
     */
    private function text(array $entries, array $found, LocaleChecker $checker): void
    {
        foreach ($entries as $entry) {
            $of = fn (Severity $severity): array => array_filter($found[$entry->code], fn (Finding $finding): bool => $finding->severity === $severity);

            $this->line(__('console.locale_check.summary', [
                'code' => $entry->code,
                'status' => $entry->status->value,
                'percent' => $checker->completeness($entry->code),
                'errors' => count($of(Severity::ERROR)),
                'warnings' => count($of(Severity::WARNING)),
                'notes' => count($of(Severity::NOTE)),
            ]));

            foreach ($found[$entry->code] as $finding) {
                // Hints can be many: they are counted, and listed with -v.
                if ($finding->severity === Severity::ERROR || $this->output->isVerbose()) {
                    $this->line("  {$finding->severity->value}  ".__("console.locale_check.rules.{$finding->rule}")."  {$finding->where}".($finding->detail === '' ? '' : "  ({$finding->detail})"));
                }
            }
        }

        if ($checker->glossary === null) {
            $this->line(__('console.locale_check.no_glossary'));
        }
    }

    /**
     * @param  array<int, LocaleEntry>  $entries
     * @param  array<string, list<Finding>>  $found
     */
    private function json(array $entries, array $found, LocaleChecker $checker): void
    {
        $this->line((string) json_encode([
            'glossary' => $checker->glossary !== null,
            'locales' => array_map(fn (LocaleEntry $entry): array => [
                'code' => $entry->code,
                'status' => $entry->status->value,
                'completeness' => $checker->completeness($entry->code),
                'findings' => $found[$entry->code],
            ], array_values($entries)),
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }
}
