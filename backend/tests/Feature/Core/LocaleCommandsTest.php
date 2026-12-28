<?php

namespace Tests\Feature\Core;

use App\Assistant\AssistantError;
use App\Assistant\ClaudeClient;
use App\Core\Locales;
use App\Core\LocaleStatus;
use App\Core\Translation\DraftTranslations;
use App\Core\Translation\LocaleChecker;
use App\Core\Translation\TranslationFiles;
use App\Core\Translation\TranslationWriter;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\Artisan;
use Mockery\MockInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * locale:list, locale:add and locale:translate (Auftrag 164 E) on a small repository of their own; the language xx never gets
 * into the real one. The Claude client is a fake: no key, no call.
 */
class LocaleCommandsTest extends TestCase
{
    private const array BACKEND = ['hello' => 'Hello :name', 'group' => ['tasks' => 'task|tasks', 'quote' => "It's done"]];

    private const array FRONTEND = ['save' => 'Save', 'nested' => ['count' => '{n} task | {n} tasks', 'title' => 'Title']];

    private string $root;

    protected function setUp(): void
    {
        parent::setUp();
        app()->setLocale('en');
        $this->root = sys_get_temp_dir().'/locale-commands-'.bin2hex(random_bytes(6));
        $this->write('config/locales.json', (string) file_get_contents(base_path('../config/locales.json')));
        $this->write('backend/lang/en/app.php', '<?php return '.var_export(self::BACKEND, true).';');
        $this->write('backend/lang/de.json', (string) json_encode(['Too many :what. Wait.' => 'Zu viele :what. Warte.']));
        $this->write('frontend/i18n/locales/en.json', (string) json_encode(self::FRONTEND));
        $this->write('handbuch/en/start.md', 'x');
        $this->bindRepository();
    }

    protected function tearDown(): void
    {
        new Filesystem()->deleteDirectory($this->root);
        parent::tearDown();
    }

    // ─── locale:list ─────────────────────────────────────────────

    public function test_the_list_shows_status_region_direction_and_completeness(): void
    {
        $this->write('frontend/i18n/locales/fr.json', (string) json_encode(['save' => 'Enregistrer', 'nested' => ['title' => 'Titre', 'count' => '']]));

        $this->artisan('locale:list')
            ->expectsTable(['Code', 'Name', 'Region', 'Direction', 'Status', 'Translated'], [
                ['de', 'Deutsch', 'de-CH', 'ltr', 'stable', '14 %'],
                ['en', 'English', 'en-GB', 'ltr', 'stable', '100 %'],
                ['fr', 'Français', 'fr-CH', 'ltr', 'beta', '28 %'],
                ['it', 'Italiano', 'it-CH', 'ltr', 'beta', '0 %'],
            ])
            ->assertSuccessful();
    }

    // ─── locale:add ──────────────────────────────────────────────

    public function test_a_new_language_gets_all_files_with_empty_texts_and_an_entry_as_draft(): void
    {
        $before = $this->read('config/locales.json');

        $this->artisan('locale:add', ['code' => 'xx', '--region' => 'xx-CH', '--name' => 'Xanisch', '--direction' => 'rtl'])->assertSuccessful();

        $this->assertSame(['hello' => '', 'group' => ['tasks' => '', 'quote' => '']], require "{$this->root}/backend/lang/xx/app.php");
        $this->assertSame(['Too many :what. Wait.' => ''], json_decode($this->read('backend/lang/xx.json'), true));
        $this->assertSame("{\n  \"save\": \"\",\n  \"nested\": {\n    \"count\": \"\",\n    \"title\": \"\"\n  }\n}\n", $this->read('frontend/i18n/locales/xx.json'));
        $this->assertDirectoryExists("{$this->root}/handbuch/xx");

        $entry = Locales::fromFile("{$this->root}/config/locales.json")->find('xx');
        $this->assertSame(['xx-CH', 'Xanisch', 'rtl', LocaleStatus::DRAFT, true], [$entry?->region, $entry?->name, $entry?->direction, $entry?->status, $entry?->ui]);
        // The other lines stay as they were.
        $this->assertStringStartsWith(rtrim(substr($before, 0, (int) strrpos($before, ']'))).",\n", $this->read('config/locales.json'));

        $this->bindRepository();
        $this->assertSame(0, Artisan::call('locale:check', ['code' => 'xx']), 'A draft is only told.');
    }

    public function test_name_and_region_have_a_value_without_the_options(): void
    {
        $this->artisan('locale:add', ['code' => 'pt-BR'])->assertSuccessful();

        $entry = Locales::fromFile("{$this->root}/config/locales.json")->find('pt-BR');
        $this->assertSame('pt-BR', $entry?->region);
        $this->assertNotSame('', $entry->name);
    }

    /** @return array<string, array{array<string, string>, string}> */
    public static function refusals(): array
    {
        return [
            'exists' => [['code' => 'fr'], 'exists already'],
            'no code' => [['code' => 'French'], 'no language code'],
            'a path' => [['code' => '../xx'], 'no language code'],
            'wrong region' => [['code' => 'xx', '--region' => 'Switzerland'], 'no language code'],
            'wrong direction' => [['code' => 'xx', '--direction' => 'down'], 'ltr or rtl'],
        ];
    }

    /** @param array<string, string> $arguments */
    #[DataProvider('refusals')]
    public function test_a_wrong_or_known_language_is_refused_and_nothing_is_written(array $arguments, string $message): void
    {
        $before = $this->tree();

        $this->artisan('locale:add', $arguments)->expectsOutputToContain($message)->assertFailed();

        $this->assertSame($before, $this->tree());
    }

    public function test_files_without_an_entry_are_not_overwritten(): void
    {
        $this->write('frontend/i18n/locales/xx.json', '{"save": "Xave"}');

        $this->artisan('locale:add', ['code' => 'xx'])->assertFailed();

        $this->assertSame('{"save": "Xave"}', $this->read('frontend/i18n/locales/xx.json'));
    }

    public function test_the_real_files_of_the_frontend_are_written_as_people_write_them(): void
    {
        $path = base_path('../frontend/i18n/locales/en.json');

        $this->assertSame(file_get_contents($path), TranslationWriter::json(json_decode((string) file_get_contents($path), true)));
    }

    // ─── locale:translate ────────────────────────────────────────

    public function test_missing_texts_are_drafted_and_texts_of_a_person_stay(): void
    {
        $this->write('frontend/i18n/locales/fr.json', (string) json_encode(['save' => 'Sauver', 'nested' => ['count' => '', 'title' => '']]));
        $asked = $this->fakeClaude();

        $this->artisan('locale:translate', ['code' => 'fr'])->expectsOutputToContain('6 drafts written')->assertSuccessful();

        $this->assertSame(['save' => 'Sauver', 'nested' => ['count' => 'fr {n} task | {n} | {n} tasks', 'title' => 'fr Title']], json_decode($this->read('frontend/i18n/locales/fr.json'), true));
        $this->assertSame(['hello' => 'fr Hello :name', 'group' => ['tasks' => 'fr task||tasks', 'quote' => "fr It's done"]], require "{$this->root}/backend/lang/fr/app.php");
        $this->assertSame(['Too many :what. Wait.' => 'fr Too many :what. Wait.'], json_decode($this->read('backend/lang/fr.json'), true));

        // The file name is given as context; the text that is there is not sent.
        $this->assertStringContainsString('File: frontend/i18n/locales/*.json', implode("\n", $asked->messages));
        $this->assertStringNotContainsString('Sauver', implode("\n", $asked->messages));
        $this->assertStringNotContainsString('"save"', implode("\n", $asked->messages));

        // Nothing is left to do.
        $this->artisan('locale:translate', ['code' => 'fr'])->expectsOutputToContain('0 drafts written')->assertSuccessful();
    }

    public function test_changed_takes_outdated_drafts_only_and_never_a_text_changed_by_hand(): void
    {
        $this->fakeClaude();
        $this->artisan('locale:translate', ['code' => 'fr'])->assertSuccessful();
        $french = json_decode($this->read('frontend/i18n/locales/fr.json'), true);
        $french['nested']['title'] = 'Titre';
        $this->write('frontend/i18n/locales/fr.json', (string) json_encode($french));
        $this->write('frontend/i18n/locales/en.json', (string) json_encode(['save' => 'Save now', 'nested' => ['count' => '{n} task | {n} tasks', 'title' => 'Heading']]));

        $this->artisan('locale:translate', ['code' => 'fr', '--changed' => true])
            ->expectsOutputToContain('Written by hand, the English text changed: frontend/i18n/locales/*.json: nested.title')
            ->expectsOutputToContain('1 drafts written')
            ->assertSuccessful();

        $after = json_decode($this->read('frontend/i18n/locales/fr.json'), true);
        $this->assertSame(['fr Save now', 'Titre'], [$after['save'], $after['nested']['title']]);
    }

    public function test_a_draft_that_breaks_a_placeholder_is_not_written(): void
    {
        $this->mock(ClaudeClient::class, fn (MockInterface $mock) => $mock->shouldReceive('ask')->andReturnUsing(
            fn (string $system, array $messages): array => ['texts' => array_map(
                fn (array $row): array => ['key' => $row['key'], 'text' => 'Bonjour :nom'],
                self::rows($messages),
            )],
        ));

        $this->artisan('locale:translate', ['code' => 'fr'])
            ->expectsOutputToContain('No usable draft (placeholder or plural form): backend/lang/*/app.php: hello')
            ->assertSuccessful();

        $this->assertSame('', (require "{$this->root}/backend/lang/fr/app.php")['hello']);
    }

    public function test_a_dry_run_calls_nothing_and_writes_nothing(): void
    {
        $this->mock(ClaudeClient::class, fn (MockInterface $mock) => $mock->shouldNotReceive('ask'));
        $before = $this->tree();

        $this->artisan('locale:translate', ['code' => 'fr', '--dry-run' => true])
            ->expectsOutputToContain('frontend/i18n/locales/*.json: 3')
            ->expectsOutputToContain('7 texts would be translated')
            ->assertSuccessful();

        $this->assertSame($before, $this->tree());
    }

    public function test_the_glossary_goes_along_when_it_is_readable(): void
    {
        $this->write('docs/glossary.md', "### task\n\n| | Term | Meaning | Do not use |\n|---|---|---|---|\n| EN | **task** | Work. Internal: ask Oliver. | — |\n| FR | tâche | Travail. | «job» |\n");
        $asked = $this->fakeClaude();

        $this->artisan('locale:translate', ['code' => 'fr'])->assertSuccessful();

        $this->assertStringContainsString('Term: task = tâche (not: job)', $asked->system);
        $this->assertStringNotContainsString('Internal', $asked->system);
    }

    public function test_a_file_with_comments_is_left_alone(): void
    {
        $file = "<?php\n\n// Checked by the lawyer.\nreturn ['hello' => ''];\n";
        $this->write('backend/lang/fr/app.php', $file);
        $this->fakeClaude();

        $this->artisan('locale:translate', ['code' => 'fr'])->expectsOutputToContain('backend/lang/fr/app.php has comments')->assertSuccessful();

        $this->assertSame($file, $this->read('backend/lang/fr/app.php'));
    }

    public function test_the_source_language_an_unknown_one_and_a_failed_call_end_with_an_error(): void
    {
        $this->artisan('locale:translate', ['code' => 'en'])->expectsOutputToContain('source language')->assertFailed();
        $this->artisan('locale:translate', ['code' => 'xx'])->expectsOutputToContain('has no language')->assertFailed();

        $this->mock(ClaudeClient::class, fn (MockInterface $mock) => $mock->shouldReceive('ask')->andThrow(new AssistantError('Not configured.')));
        $this->artisan('locale:translate', ['code' => 'fr'])->expectsOutputToContain('Not configured.')->assertFailed();
    }

    public function test_an_empty_text_shows_the_english_one(): void
    {
        $this->artisan('locale:add', ['code' => 'xx'])->assertSuccessful();
        app('translator')->addNamespace('probe', "{$this->root}/backend/lang");

        $this->assertSame('Hello Ada', __('probe::app.hello', ['name' => 'Ada'], 'xx'));
        $this->assertSame("It's done", __('probe::app.group.quote', [], 'xx'));
    }

    public function test_no_language_of_the_tests_is_in_the_repository(): void
    {
        $this->assertNull(Locales::fromFile(base_path('../config/locales.json'))->find('xx'));
        $this->assertSame([], new TranslationFiles(base_path('..'))->files('xx'));
    }

    // ─── Helpers ─────────────────────────────────────────────────

    /** A Claude that answers "fr <text>"; with the plural forms of French. What it was asked is kept. */
    private function fakeClaude(): object
    {
        $asked = new class
        {
            public string $system = '';

            /** @var list<string> */
            public array $messages = [];
        };

        $this->mock(ClaudeClient::class, fn (MockInterface $mock) => $mock->shouldReceive('ask')->andReturnUsing(
            function (string $system, array $messages) use ($asked): array {
                $asked->system = $system;
                $asked->messages[] = $messages[0]['content'];

                return ['texts' => array_map(fn (array $row): array => [
                    'key' => $row['key'],
                    'text' => 'fr '.str_replace([' | {n} tasks', '|tasks'], [' | {n} | {n} tasks', '||tasks'], $row['text']),
                ], self::rows($messages))];
            },
        ));

        return $asked;
    }

    /**
     * @param  list<array{role: string, content: string}>  $messages
     * @return list<array{key: string, text: string}>
     */
    private static function rows(array $messages): array
    {
        return json_decode(explode("\n", $messages[0]['content'], 2)[1], true, 512, JSON_THROW_ON_ERROR);
    }

    private function bindRepository(): void
    {
        $locales = Locales::fromFile("{$this->root}/config/locales.json");
        $this->app->instance(Locales::class, $locales);
        $this->app->bind(LocaleChecker::class, fn (): LocaleChecker => new LocaleChecker($this->root, $locales));
        $this->app->bind(DraftTranslations::class, fn (): DraftTranslations => new DraftTranslations($this->root, $locales, new LocaleChecker($this->root, $locales)));
    }

    /** @return array<string, string> path => content */
    private function tree(): array
    {
        $files = [];

        foreach (new Filesystem()->allFiles($this->root, true) as $file) {
            $files[$file->getRelativePathname()] = $file->getContents();
        }

        ksort($files);

        return $files;
    }

    private function read(string $path): string
    {
        return (string) file_get_contents("{$this->root}/{$path}");
    }

    private function write(string $path, string $content): void
    {
        new Filesystem()->ensureDirectoryExists(dirname("{$this->root}/{$path}"));
        file_put_contents("{$this->root}/{$path}", $content);
    }
}
