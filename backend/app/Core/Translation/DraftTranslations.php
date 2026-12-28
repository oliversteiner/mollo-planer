<?php

namespace App\Core\Translation;

use App\Core\LocaleEntry;
use App\Core\Locales;

/**
 * Drafts of the missing texts of a language (Auftrag 164 E): interface and backend, not the manual. A text of a person is
 * never overwritten, a draft that breaks a placeholder or a plural form is not written.
 */
final readonly class DraftTranslations
{
    private const int BATCH = 40;

    private TranslationFiles $files;

    private TranslationWriter $writer;

    /** @param string $root The folder of the repository */
    public function __construct(public string $root, private Locales $locales, private LocaleChecker $checker)
    {
        $this->files = new TranslationFiles($root);
        $this->writer = new TranslationWriter($root);
    }

    /**
     * What there is to translate: the missing texts, or with $changed the drafts whose source changed. A text of a person
     * whose source changed stands under "byHand", a file with comments under "skipped".
     *
     * @return array{texts: array<string, array<string, string>>, byHand: list<string>, skipped: list<string>}
     */
    public function plan(string $code, bool $changed): array
    {
        $existing = $this->files->texts($code);
        $ledger = $this->ledger($code);
        $plan = ['texts' => [], 'byHand' => [], 'skipped' => []];

        foreach ($this->checker->sourceTexts() as $file => $texts) {
            $wanted = [];

            foreach ($texts as $key => $source) {
                $key = (string) $key;
                $text = $existing[$file][$key] ?? '';

                if (trim($source) === '') {
                    continue;
                }
                if (! $changed && trim($text) === '') {
                    $wanted[$key] = $source;
                }
                if ($changed && trim($text) !== '' && $ledger->isOutdated($file, $key, $source)) {
                    if ($ledger->isDraft($file, $key, $text)) {
                        $wanted[$key] = $source;
                    } else {
                        $plan['byHand'][] = "{$file}: {$key}";
                    }
                }
            }

            if ($wanted !== [] && $this->writer->hasComments($file, $code)) {
                $plan['skipped'][] = TranslationWriter::path($file, $code);
            } elseif ($wanted !== []) {
                $plan['texts'][$file] = $wanted;
            }
        }

        return $plan;
    }

    /**
     * Translates and writes, file by file: what is done stays when a later call fails.
     *
     * @param  array<string, array<string, string>>  $plan  File => key => source text
     * @return array{drafts: int, refused: list<string>}
     */
    public function run(LocaleEntry $target, array $plan, TextTranslator $translator): array
    {
        $source = $this->locales->source();
        $ledger = $this->ledger($target->code);
        $drafts = 0;
        $refused = [];

        foreach ($plan as $file => $texts) {
            foreach (array_chunk($texts, self::BATCH, true) as $batch) {
                $answer = $translator->translate($batch, $source, $target, $file, $this->checker->glossary);
                $existing = $this->files->texts($target->code)[$file] ?? [];

                foreach ($batch as $key => $text) {
                    $draft = trim($answer[$key] ?? '');

                    if (! $this->isUsable($text, $draft, $target->code, str_starts_with($file, 'backend/'))) {
                        $refused[] = "{$file}: {$key}";

                        continue;
                    }

                    $existing[$key] = $draft;
                    $ledger->record($file, $key, $text, $draft);
                    $drafts++;
                }

                $this->writer->write($file, $target->code, $this->nested($file), $existing);
                $ledger->save();
            }
        }

        return ['drafts' => $drafts, 'refused' => $refused];
    }

    /** The files of a new language, every text empty. */
    public function createFiles(string $code): void
    {
        foreach (array_keys($this->checker->sourceTexts()) as $file) {
            $this->writer->write($file, $code, $this->nested($file), []);
        }
    }

    private function isUsable(string $source, string $draft, string $code, bool $backend): bool
    {
        return $draft !== ''
            && MessageRules::placeholders($source, $backend) === MessageRules::placeholders($draft, $backend)
            && MessageRules::pluralProblem($source, $draft, $this->locales->source()->code, $code, $backend) === null;
    }

    /** @return array<array-key, mixed> */
    private function nested(string $file): array
    {
        return $file === TranslationFiles::SENTENCES
            ? $this->checker->sourceTexts()[$file]
            : $this->files->read(TranslationWriter::path($file, $this->locales->source()->code));
    }

    private function ledger(string $code): DraftLedger
    {
        return new DraftLedger("{$this->root}/config/translations/{$code}.json");
    }
}
