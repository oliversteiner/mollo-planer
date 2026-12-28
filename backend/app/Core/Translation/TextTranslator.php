<?php

namespace App\Core\Translation;

use App\Core\LocaleEntry;

/** Drafts translations (locale:translate). The app brings the implementation; the base knows no AI. */
interface TextTranslator
{
    /**
     * @param  array<string, string>  $texts  Key => text in the source language
     * @param  string  $file  The file of the texts, as context
     * @return array<string, string> Key => draft; a key may be left out
     */
    public function translate(array $texts, LocaleEntry $source, LocaleEntry $target, string $file, ?AppGlossary $glossary): array;
}
