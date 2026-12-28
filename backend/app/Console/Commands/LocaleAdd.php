<?php

namespace App\Console\Commands;

use App\Core\Locales;
use App\Core\LocaleStatus;
use App\Core\Translation\DraftTranslations;
use App\Core\Translation\LocaleListFile;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Locale;

/** Makes the files of a new language, every text empty, and its entry in config/locales.json as a draft. */
#[Signature('locale:add
    {code : Language code (BCP 47), for example fr or pt-BR}
    {--region= : Language with its country for dates and numbers, for example fr-CH}
    {--name= : Its own name, for example Français}
    {--direction=ltr : ltr or rtl}')]
#[Description('Add a language as a draft: files with empty texts and the entry in config/locales.json')]
class LocaleAdd extends Command
{
    public function handle(Locales $locales, DraftTranslations $drafts): int
    {
        $root = $drafts->root;
        $code = (string) $this->argument('code');
        $region = (string) ($this->option('region') ?: $code);
        $direction = (string) $this->option('direction');
        $problem = match (true) {
            ! Locales::isCode($code) => __('console.locale_add.no_code', ['code' => $code]),
            ! Locales::isCode($region) => __('console.locale_add.no_code', ['code' => $region]),
            ! in_array($direction, ['ltr', 'rtl'], true) => __('console.locale_add.direction'),
            $locales->find($code) !== null, is_dir("{$root}/backend/lang/{$code}"), is_file("{$root}/frontend/i18n/locales/{$code}.json"), is_dir("{$root}/handbuch/{$code}") => __('console.locale_add.exists', ['code' => $code]),
            default => null,
        };

        if ($problem !== null) {
            $this->components->error($problem);

            return self::FAILURE;
        }

        $drafts->createFiles($code);
        mkdir("{$root}/handbuch/{$code}", 0755, true);
        // Git keeps no empty folder.
        touch("{$root}/handbuch/{$code}/.gitkeep");
        new LocaleListFile("{$root}/config/locales.json")->add([
            'code' => $code,
            'region' => $region,
            'name' => (string) ($this->option('name') ?: self::ownName($code)),
            'direction' => $direction,
            'status' => LocaleStatus::DRAFT->value,
            'platform' => 'web',
            'ui' => true,
        ]);
        $this->components->info(__('console.locale_add.done', ['code' => $code]));

        return self::SUCCESS;
    }

    /** "Français" for "fr", when PHP knows it (intl), else the code. */
    private static function ownName(string $code): string
    {
        $name = class_exists(Locale::class) ? (string) Locale::getDisplayLanguage($code, $code) : '';

        return $name === '' ? $code : mb_strtoupper(mb_substr($name, 0, 1)).mb_substr($name, 1);
    }
}
