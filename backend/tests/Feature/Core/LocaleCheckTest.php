<?php

namespace Tests\Feature\Core;

use App\Console\Commands\LocaleCheck;
use App\Core\Locales;
use App\Core\Translation\Finding;
use App\Core\Translation\LocaleChecker;
use App\Core\Translation\Severity;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\Artisan;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** locale:check (Auftrag 164 D): one small repository per rule, and the real texts. */
class LocaleCheckTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        parent::setUp();
        app()->setLocale('en');
        $this->root = sys_get_temp_dir().'/locale-check-'.bin2hex(random_bytes(6));
    }

    protected function tearDown(): void
    {
        new Filesystem()->deleteDirectory($this->root);
        parent::tearDown();
    }

    /** German and English have the same keys and no error: this is what the CI asks too. */
    public function test_the_stable_languages_of_the_repository_have_no_errors(): void
    {
        foreach (['de', 'en'] as $code) {
            $exit = Artisan::call('locale:check', ['code' => $code]);
            $this->assertNotSame(1, $exit, Artisan::output());
        }
    }

    public function test_a_beta_of_the_repository_only_warns(): void
    {
        $this->assertSame(2, Artisan::call('locale:check', ['code' => 'fr']));
        $this->assertStringContainsString('fr (beta): 0 % translated, 0 errors', Artisan::output());
    }

    /** @return array<string, array{string, string, string|null, string}> file, English, French (null: no key), rule */
    public static function violations(): array
    {
        return [
            'missing' => ['json', 'Save', null, 'missing'],
            'empty' => ['json', 'Save', '', 'empty'],
            'placeholder of the frontend' => ['json', 'Hello {name}', 'Bonjour {nom}', 'placeholders'],
            'placeholder of the backend' => ['php', 'Hello :name', 'Bonjour :nom', 'placeholders'],
            'part of an ICU text' => ['json', '{count, plural, one {# task} other {# tasks}}', '{number, plural, one {# tâche} other {# tâches}}', 'placeholders'],
            'plural of the frontend' => ['json', '{n} task | {n} tasks', '{n} tâche | {n} tâches', 'plural'],
            'plural of the backend' => ['php', 'task|tasks', 'tâche', 'plural'],
            'plural with numbers' => ['php', '{0} none|{1} one|[2,*] :count', '{0} aucune|[1,*] :count', 'plural'],
            'ICU text without its plural' => ['json', '{count, plural, one {# task} other {# tasks}}', '{count, plural} tâches', 'plural'],
            'untranslated sentence' => ['json', 'The project is gone', 'The project is gone', 'identical'],
            'much longer' => ['json', 'Save the task', 'Enregistrer définitivement la tâche', 'length'],
        ];
    }

    #[DataProvider('violations')]
    public function test_each_rule_finds_its_violation(string $file, string $english, ?string $french, string $rule): void
    {
        $texts = fn (?string $text): array => ['kept' => 'x', ...($text === null ? [] : ['text' => $text])];
        $this->repository(['en' => [$file => $texts($english)], 'fr' => [$file => $texts($french)]]);

        $found = $this->check('fr');

        $this->assertSame([$rule], array_values(array_unique(array_column($found, 'rule'))));
        $this->assertStringEndsWith(': text', $found[0]->where);
    }

    /** @return array<string, array{string, string, string}> file, English, French */
    public static function goodTexts(): array
    {
        return [
            'three plural forms' => ['json', '{n} task | {n} tasks', '{n} tâche | {n} de tâches | {n} tâches'],
            'a form of its own for zero' => ['json', 'none | {n} task | {n} tasks', 'aucune | {n} tâche | {n} de tâches | {n} tâches'],
            'order of the placeholders' => ['json', '{a} of {b}', '{b} : {a}'],
            'a time is no placeholder' => ['php', 'At 12:30 for :name', 'À 12:30 pour :name'],
            'capitals of a placeholder' => ['php', ':Name is gone', 'Parti : :name'],
            'a literal' => ['json', "me{'@'}example.com", "moi{'@'}example.com"],
            'a name' => ['json', 'Font Awesome', 'Font Awesome'],
            'a single word' => ['json', 'Status', 'Status'],
            'a short text' => ['json', 'Save', 'Enregistrer'],
        ];
    }

    #[DataProvider('goodTexts')]
    public function test_a_good_translation_has_no_finding(string $file, string $english, string $french): void
    {
        $this->repository(['en' => [$file => ['text' => $english]], 'fr' => [$file => ['text' => $french]]]);

        $this->assertSame([], $this->check('fr'));
    }

    public function test_a_key_the_source_lacks_and_a_foreign_key_are_found(): void
    {
        $this->repository([
            'en' => ['json' => ['behoben' => 'Fixed']],
            'de' => ['json' => ['behoben' => 'Behoben']],
            'fr' => ['json' => ['behoben' => 'Corrigé', 'more' => 'Plus']],
        ]);

        $this->assertSame(['extra', 'frontend/i18n/locales/*.json: more'], [$this->check('fr')[0]->rule, $this->check('fr')[0]->where]);
        $this->assertSame(['key', 'frontend/i18n/locales/*.json: behoben (behoben)'], [$this->check('en')[0]->rule, $this->check('en')[0]->where]);
    }

    public function test_the_sentences_of_the_packages_and_the_chapters_of_the_manual_are_checked(): void
    {
        $this->repository(['en' => ['json' => ['a' => 'A']], 'de' => ['json' => ['a' => 'A']], 'fr' => ['json' => ['a' => 'A']]]);
        $this->write('backend/lang/de.json', (string) json_encode(['Too many :what. Wait.' => 'Zu viele :what. Warte.']));
        $this->write('backend/lang/fr.json', (string) json_encode(['Too many :what. Wait.' => 'Trop. Attends.']));
        $this->write('handbuch/en/start.md', 'x');
        $this->write('handbuch/fr/seul.md', 'x');

        $found = array_map(fn (Finding $finding): string => "{$finding->rule} {$finding->where}", $this->check('fr'));

        $this->assertSame(['placeholders backend/lang/*.json: Too many :what. Wait.', 'chapter handbuch/fr/start.md', 'extra handbuch/fr/seul.md'], $found);
        $this->assertSame([], array_filter($this->check('de'), fn (Finding $finding): bool => $finding->rule !== 'chapter'));
    }

    public function test_the_words_the_glossary_avoids_are_found_when_it_is_readable(): void
    {
        $this->repository(['en' => ['json' => ['a' => 'Select the button']], 'fr' => ['json' => ['a' => 'Le Bouton rouge']]]);
        $this->assertNull($this->checker()->glossary);
        $this->assertSame([], $this->check('fr'));

        $this->write('docs/glossary.md', "# Glossary\n\nNo table here.\n");
        $this->assertNull($this->checker()->glossary);

        $this->write('docs/glossary.md', "## Terms\n\n### button\n\n| | Term | Meaning | Do not use |\n|---|---|---|---|\n| EN | **button** | It does something. | — |\n| FR | touche | Fait quelque chose. | «bouton», bouton-poussoir (vieux) |\n");
        $this->assertSame(['bouton' => 'touche', 'bouton-poussoir' => 'touche'], $this->checker()->glossary?->avoided('fr'));
        $this->assertSame(['word', 'bouton → touche'], [$this->check('fr')[0]->rule, $this->check('fr')[0]->detail]);
        $this->assertSame([], $this->check('en'));
    }

    public function test_the_status_of_the_language_decides_what_an_error_is_worth(): void
    {
        $exit = function (string $status): int {
            $this->repository(['en' => ['json' => ['a' => 'A']], 'fr' => ['json' => ['a' => '']]], $status);

            return Artisan::call('locale:check', ['code' => 'fr']);
        };

        $this->assertSame([1, 2, 0], [$exit('stable'), $exit('beta'), $exit('draft')]);
        $this->assertStringContainsString('fr (draft): 0 % translated, 0 errors, 0 warnings, 1 notes', Artisan::output());
        $this->assertSame(0, LocaleCheck::exitCode([]));
    }

    public function test_the_output_says_that_the_glossary_is_skipped_and_the_code_stays(): void
    {
        $this->repository(['en' => ['json' => ['a' => 'A']]]);

        $this->assertSame(0, Artisan::call('locale:check', ['code' => 'en']));
        $this->assertStringContainsString('Glossary check skipped: no readable `docs/glossary.md` (Auftrag 162)', Artisan::output());
    }

    public function test_json_and_wrong_arguments(): void
    {
        $this->repository(['en' => ['json' => ['a' => 'A']], 'fr' => ['json' => ['a' => '']]]);

        Artisan::call('locale:check', ['--format' => 'json']);
        $answer = json_decode(Artisan::output(), true, 512, JSON_THROW_ON_ERROR);
        $french = array_column($answer['locales'], null, 'code')['fr'];
        $this->assertFalse($answer['glossary']);
        $this->assertSame(0, $french['completeness']);
        $this->assertSame(['rule' => 'empty', 'severity' => 'error', 'where' => 'frontend/i18n/locales/*.json: a', 'detail' => ''], $french['findings'][0]);

        $this->assertSame(1, Artisan::call('locale:check', ['code' => 'xx']));
        $this->assertSame(1, Artisan::call('locale:check', ['--format' => 'xml']));
    }

    public function test_errors_weigh_more_than_warnings(): void
    {
        $this->assertSame(1, LocaleCheck::exitCode([new Finding('a', Severity::WARNING, 'x'), new Finding('b', Severity::ERROR, 'x')]));
    }

    /**
     * A repository with these texts, and the command working on it.
     *
     * @param  array<string, array<string, array<string, string>>>  $languages  code => "json" (frontend) or "php" (backend) => texts
     */
    private function repository(array $languages, string $status = 'stable'): void
    {
        foreach ($languages as $code => $files) {
            foreach ($files as $kind => $texts) {
                $kind === 'json'
                    ? $this->write("frontend/i18n/locales/{$code}.json", (string) json_encode($texts))
                    : $this->write("backend/lang/{$code}/app.php", '<?php return '.var_export($texts, true).';');
            }
        }

        $row = fn (string $code, string $status = 'stable'): array => ['code' => $code, 'region' => $code, 'name' => $code, 'direction' => 'ltr', 'status' => $status, 'platform' => 'web', 'ui' => true];
        $locales = new Locales(['default' => 'en', 'source' => 'en', 'locales' => [$row('en'), ...(isset($languages['de']) ? [$row('de')] : []), $row('fr', $status)]]);
        $this->app->instance(Locales::class, $locales);
        $this->app->bind(LocaleChecker::class, fn (): LocaleChecker => new LocaleChecker($this->root, $locales));
    }

    private function checker(): LocaleChecker
    {
        return $this->app->make(LocaleChecker::class);
    }

    /** @return list<Finding> */
    private function check(string $code): array
    {
        $entry = $this->app->make(Locales::class)->find($code);
        $this->assertNotNull($entry);

        return $this->checker()->check($entry);
    }

    private function write(string $path, string $content): void
    {
        new Filesystem()->ensureDirectoryExists(dirname("{$this->root}/{$path}"));
        file_put_contents("{$this->root}/{$path}", $content);
    }
}
