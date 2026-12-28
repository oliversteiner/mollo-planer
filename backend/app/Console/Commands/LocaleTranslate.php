<?php

namespace App\Console\Commands;

use App\Assistant\AssistantError;
use App\Core\Locales;
use App\Core\Translation\DraftTranslations;
use App\Core\Translation\TextTranslator;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/** Drafts the missing texts of a language with the Claude API. A real run needs ANTHROPIC_API_KEY and costs tokens. */
#[Signature('locale:translate
    {code : Language of config/locales.json}
    {--changed : The drafts whose English text changed, not the missing texts}
    {--dry-run : Show what would be translated, call nothing and write nothing}')]
#[Description('Draft missing translations with the Claude API; texts written by hand are never overwritten')]
class LocaleTranslate extends Command
{
    public function handle(Locales $locales, DraftTranslations $drafts): int
    {
        $entry = $locales->find((string) $this->argument('code'));

        if ($entry === null || $entry->code === $locales->source()->code) {
            $this->components->error($entry === null
                ? __('console.locale_check.unknown', ['code' => $this->argument('code')])
                : __('console.locale_translate.source'));

            return self::FAILURE;
        }

        $plan = $drafts->plan($entry->code, (bool) $this->option('changed'));

        foreach ($plan['skipped'] as $file) {
            $this->components->warn(__('console.locale_translate.skipped', ['file' => $file]));
        }
        foreach ($plan['byHand'] as $where) {
            $this->line(__('console.locale_translate.by_hand', ['where' => $where]));
        }

        if ($this->option('dry-run')) {
            foreach ($plan['texts'] as $file => $texts) {
                $this->line("{$file}: ".count($texts));

                if ($this->output->isVerbose()) {
                    foreach (array_keys($texts) as $key) {
                        $this->line("  {$key}");
                    }
                }
            }

            $this->components->info(__('console.locale_translate.dry_run', ['count' => array_sum(array_map(count(...), $plan['texts']))]));

            return self::SUCCESS;
        }

        try {
            // Only here: a dry run needs no client.
            $result = $drafts->run($entry, $plan['texts'], $this->laravel->make(TextTranslator::class));
        } catch (AssistantError $error) {
            $this->components->error($error->getMessage());

            return self::FAILURE;
        }

        foreach ($result['refused'] as $where) {
            $this->components->warn(__('console.locale_translate.refused', ['where' => $where]));
        }

        $this->components->info(__('console.locale_translate.done', ['count' => $result['drafts']]));

        return self::SUCCESS;
    }
}
