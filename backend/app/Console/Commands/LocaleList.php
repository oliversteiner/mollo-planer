<?php

namespace App\Console\Commands;

use App\Core\LocaleEntry;
use App\Core\Locales;
use App\Core\Translation\LocaleChecker;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/** The languages of config/locales.json and how complete they are. */
#[Signature('locale:list')]
#[Description('List the languages with their status and how much is translated')]
class LocaleList extends Command
{
    public function handle(Locales $locales, LocaleChecker $checker): int
    {
        $this->table(
            array_map(fn (string $column): string => (string) __("console.locale_list.{$column}"), ['code', 'name', 'region', 'direction', 'status', 'translated']),
            array_map(fn (LocaleEntry $entry): array => [$entry->code, $entry->name, $entry->region, $entry->direction, $entry->status->value, $checker->completeness($entry->code).' %'], $locales->all()),
        );

        return self::SUCCESS;
    }
}
