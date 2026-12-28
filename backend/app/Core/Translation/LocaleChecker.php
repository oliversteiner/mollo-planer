<?php

namespace App\Core\Translation;

use App\Core\LocaleEntry;
use App\Core\Locales;
use App\Core\LocaleStatus;

/**
 * Checks the texts of a language against the source (Auftrag 164 D): the one set of rules for the command locale:check, the
 * tests and the CI. What an error is worth depends on the status of the language: in a beta it is a warning, in a draft a note.
 */
final readonly class LocaleChecker
{
    private TranslationFiles $files;

    public ?AppGlossary $glossary;

    /** @param string $root The folder of the repository */
    public function __construct(private string $root, private Locales $locales)
    {
        $this->files = new TranslationFiles($root);
        $this->glossary = AppGlossary::fromFile($root.'/docs/glossary.md');
    }

    /** @return list<Finding> */
    public function check(LocaleEntry $entry): array
    {
        $found = $entry->code === $this->locales->source()->code ? $this->source($entry->code) : $this->translation($entry->code);
        $most = match ($entry->status) {
            LocaleStatus::STABLE => Severity::ERROR,
            LocaleStatus::BETA => Severity::WARNING,
            LocaleStatus::DRAFT => Severity::NOTE,
        };

        return array_map(fn (Finding $finding): Finding => $finding->atMost($most), $found);
    }

    /** How much of the source a language has, in whole percent; 100 only when nothing is missing. */
    public function completeness(string $code): int
    {
        $source = $this->sourceTexts();
        $texts = $this->files->texts($code);
        $all = $done = 0;

        foreach ($source as $file => $keys) {
            foreach (array_keys($keys) as $key) {
                $all++;
                $done += trim($texts[$file][$key] ?? ($code === $this->locales->source()->code ? 'source' : '')) === '' ? 0 : 1;
            }
        }

        return $all === 0 ? 100 : intdiv($done * 100, $all);
    }

    /**
     * The texts of the source language. The sentences of the packages (lang/<code>.json) have no file there: they are their
     * own keys, taken from the stable translations.
     *
     * @return array<string, array<string, string>>
     */
    public function sourceTexts(): array
    {
        $texts = $this->files->texts($this->locales->source()->code);

        foreach ($this->locales->all() as $entry) {
            if ($entry->status === LocaleStatus::STABLE && $entry->code !== $this->locales->source()->code) {
                foreach (array_keys($this->files->sentences($entry->code)) as $sentence) {
                    $texts[TranslationFiles::SENTENCES][$sentence] = (string) $sentence;
                }
            }
        }

        return $texts;
    }

    /** @return list<Finding> */
    private function source(string $code): array
    {
        $texts = $this->files->texts($code);
        $translations = [];

        foreach ($this->locales->all() as $entry) {
            if ($entry->status === LocaleStatus::STABLE && $entry->code !== $code) {
                $translations[] = $this->files->texts($entry->code);
            }
        }

        $found = array_map(fn (string $where): Finding => new Finding('key', Severity::ERROR, $where), KeyRules::foreign($texts, $translations));

        foreach ($texts as $file => $keys) {
            foreach ($keys as $key => $text) {
                if (trim($text) === '') {
                    $found[] = new Finding('empty', Severity::ERROR, "{$file}: {$key}");
                }
            }
        }

        return [...$found, ...$this->words($texts, $code)];
    }

    /** @return list<Finding> */
    private function translation(string $code): array
    {
        $source = $this->sourceTexts();
        $texts = $this->files->texts($code);
        $sourceCode = $this->locales->source()->code;
        $found = [];

        foreach ($source as $file => $keys) {
            if (! isset($texts[$file])) {
                $found[] = new Finding('missing', Severity::ERROR, $file, (string) count($keys));

                continue;
            }

            foreach (KeyRules::missing([$file => $keys], $texts) as $where) {
                $found[] = new Finding('missing', Severity::ERROR, $where);
            }
            foreach (KeyRules::missing([$file => $texts[$file]], $source) as $where) {
                $found[] = new Finding('extra', Severity::ERROR, $where);
            }
            foreach (array_intersect_key($keys, $texts[$file]) as $key => $text) {
                array_push($found, ...$this->text("{$file}: {$key}", $text, $texts[$file][$key], $sourceCode, $code, str_starts_with($file, 'backend/')));
            }
        }

        foreach (array_keys(array_diff_key($texts, $source)) as $file) {
            $found[] = new Finding('extra', Severity::ERROR, $file);
        }

        return [...$found, ...$this->words($texts, $code), ...$this->chapters($code)];
    }

    /** @return list<Finding> */
    private function text(string $where, string $source, string $translation, string $sourceCode, string $code, bool $backend): array
    {
        if (trim($translation) === '') {
            return trim($source) === '' ? [] : [new Finding('empty', Severity::ERROR, $where)];
        }

        $found = [];
        $wanted = MessageRules::placeholders($source, $backend);
        $given = MessageRules::placeholders($translation, $backend);

        if ($wanted !== $given) {
            $found[] = new Finding('placeholders', Severity::ERROR, $where, (implode(' ', $given) ?: '–').' / '.(implode(' ', $wanted) ?: '–'));
        }

        $plural = MessageRules::pluralProblem($source, $translation, $sourceCode, $code, $backend);

        if ($plural !== null) {
            $found[] = new Finding('plural', Severity::ERROR, $where, $plural);
        }
        if (MessageRules::isUntranslated($source, $translation)) {
            $found[] = new Finding('identical', Severity::WARNING, $where);
        }
        if (MessageRules::isMuchLonger($source, $translation)) {
            $found[] = new Finding('length', Severity::WARNING, $where, mb_strlen($translation).' / '.mb_strlen($source));
        }

        return $found;
    }

    /**
     * Words the glossary tells not to use.
     *
     * @param  array<string, array<string, string>>  $texts
     * @return list<Finding>
     */
    private function words(array $texts, string $code): array
    {
        $found = [];

        foreach ($this->glossary?->avoided($code) ?? [] as $word => $term) {
            foreach ($texts as $file => $keys) {
                foreach ($keys as $key => $text) {
                    if (preg_match('/(?<!\p{L})'.preg_quote((string) $word, '/').'(?!\p{L})/iu', $text) === 1) {
                        $found[] = new Finding('word', Severity::ERROR, "{$file}: {$key}", "{$word} → {$term}");
                    }
                }
            }
        }

        return $found;
    }

    /** @return list<Finding> */
    private function chapters(string $code): array
    {
        $own = $this->files->chapters($code);
        $source = $this->files->chapters($this->locales->source()->code);

        return [
            ...array_map(fn (string $file): Finding => new Finding('chapter', Severity::ERROR, "handbuch/{$code}/{$file}"), array_values(array_diff($source, $own))),
            ...array_map(fn (string $file): Finding => new Finding('extra', Severity::ERROR, "handbuch/{$code}/{$file}"), array_values(array_diff($own, $source))),
        ];
    }
}
