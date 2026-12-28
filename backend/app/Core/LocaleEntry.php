<?php

namespace App\Core;

/** One language of config/locales.json. */
final readonly class LocaleEntry
{
    /**
     * @param  string  $code  BCP 47, the name of the files of the language: "de"
     * @param  string  $region  BCP 47 with the country, for dates, numbers and money: "de-CH"
     * @param  string  $name  Its own name: "Deutsch"
     * @param  string  $direction  "ltr" or "rtl"
     * @param  bool  $ui  A language of the interface; otherwise only for content
     */
    public function __construct(
        public string $code,
        public string $region,
        public string $name,
        public string $direction,
        public LocaleStatus $status,
        public string $platform,
        public bool $ui,
    ) {}

    /** May people choose it: a language of the interface that is no draft. */
    public function isAvailable(): bool
    {
        return $this->ui && $this->status !== LocaleStatus::DRAFT;
    }
}
