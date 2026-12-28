<?php

namespace Tests\Feature\Core;

use App\Core\LocaleCode;
use App\Core\LocaleEntry;
use App\Core\Locales;
use App\Core\LocaleStatus;
use App\Models\Project;
use App\Models\User;
use App\Planer\PlanLocales;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

/** The list of languages (config/locales.json) and what the backend makes of it (Auftrag 164 A). */
class LocalesTest extends TestCase
{
    use RefreshDatabase;

    /** @param array<string, mixed> $changes */
    private static function row(string $code, array $changes = []): array
    {
        return [...['code' => $code, 'region' => $code, 'name' => $code, 'direction' => 'ltr', 'status' => 'stable', 'platform' => 'web', 'ui' => true], ...$changes];
    }

    /** @param list<array<string, mixed>> $rows */
    private static function list(array $rows, string $default = 'de', string $source = 'en'): Locales
    {
        return new Locales(['default' => $default, 'source' => $source, 'locales' => $rows]);
    }

    public function test_the_list_of_the_repository(): void
    {
        $locales = app(Locales::class);

        $this->assertSame(['de', 'en', 'fr', 'it'], array_column($locales->all(), 'code'));
        $this->assertSame(['de-CH', 'en-GB', 'fr-CH', 'it-CH'], array_column($locales->ui(), 'region'));
        $this->assertSame('de', $locales->default()->code);
        $this->assertSame('en', $locales->source()->code);
        $this->assertSame(LocaleStatus::BETA, $locales->find('fr')?->status);
        $this->assertNull($locales->find('xx'));
    }

    public function test_only_languages_of_the_interface_that_are_no_draft_are_available(): void
    {
        $locales = self::list([self::row('de'), self::row('en'), self::row('fr', ['status' => 'beta']), self::row('it', ['status' => 'draft']), self::row('rm', ['ui' => false])]);

        $this->assertSame(['de', 'en', 'fr'], $locales->availableCodes());
        $this->assertSame(['de', 'en', 'fr', 'it'], array_map(fn (LocaleEntry $entry): string => $entry->code, $locales->ui()));
        $this->assertFalse($locales->isAvailable('it'));
        $this->assertFalse($locales->isAvailable('rm'));
        $this->assertFalse($locales->isAvailable('xx'));
    }

    /** @return array<string, array{list<array<string, mixed>>, string}> */
    public static function brokenLists(): array
    {
        $base = [self::row('de'), self::row('en')];

        return [
            'twice' => [[...$base, self::row('de')], 'listed twice'],
            'no code' => [[...$base, self::row('French')], 'no language code'],
            'unknown status' => [[...$base, self::row('fr', ['status' => 'done'])], 'draft, beta or stable'],
            'unknown direction' => [[...$base, self::row('fr', ['direction' => 'down'])], 'ltr or rtl'],
            'no name' => [[...$base, self::row('fr', ['name' => ''])], 'name is missing'],
            'source missing' => [[self::row('de')], '"source" must name'],
            'default is a draft' => [[self::row('de', ['status' => 'draft']), self::row('en')], '"default" must name'],
        ];
    }

    /** @param list<array<string, mixed>> $rows */
    #[DataProvider('brokenLists')]
    public function test_a_broken_list_says_what_is_wrong(array $rows, string $message): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage($message);

        self::list($rows);
    }

    public function test_a_code_outside_the_list_is_refused(): void
    {
        $this->assertSame('de', LocaleCode::from('de')->value);
        $this->assertNull(LocaleCode::tryFrom('xx'));
        $this->assertNull(LocaleCode::tryFrom(''));

        $this->expectException(InvalidArgumentException::class);
        (new Project)->fill(['locale' => 'xx']);
    }

    /** @return array<string, array{string, string}> */
    public static function acceptedLanguages(): array
    {
        return [
            'the frontend in German' => ['de', 'de'],
            'the frontend in English' => ['en', 'en'],
            'a country' => ['fr-CH', 'fr'],
            'a country with others after it' => ['fr-CH, fr;q=0.9, en;q=0.8, de;q=0.7', 'fr'],
            'the first is unknown' => ['es-ES, it-CH;q=0.9, de;q=0.5', 'it'],
            'by weight, not by order' => ['de;q=0.5, en-US;q=0.9', 'en'],
        ];
    }

    #[DataProvider('acceptedLanguages')]
    public function test_accept_language_takes_the_best_match(string $header, string $expected): void
    {
        Route::middleware('api')->get('/locale-probe', fn (): string => app()->getLocale());

        $this->assertSame($expected, $this->withHeader('Accept-Language', $header)->get('/locale-probe')->content());
    }

    public function test_a_draft_is_not_chosen_by_accept_language(): void
    {
        $this->app->instance(Locales::class, self::list([self::row('de'), self::row('en'), self::row('fr', ['status' => 'draft'])]));
        Route::middleware('api')->get('/locale-probe', fn (): string => app()->getLocale());

        $this->assertSame('en', $this->withHeader('Accept-Language', 'fr-CH, en;q=0.5')->get('/locale-probe')->content());
    }

    public function test_a_language_without_texts_answers_in_english_never_with_a_key(): void
    {
        $this->assertDirectoryDoesNotExist(lang_path('xx'));
        $english = __('billing.pdf.title', [], 'en');

        app()->setLocale('xx');

        $this->assertSame('Invoice', $english);
        $this->assertSame($english, __('billing.pdf.title'));
        $this->assertSame(__('validation.required', ['attribute' => 'x'], 'en'), __('validation.required', ['attribute' => 'x']));
    }

    public function test_the_language_of_an_account_comes_before_that_of_the_app(): void
    {
        config(['app.default_locale' => 'de']);
        app()->setLocale('en');
        $user = User::factory()->create();

        $this->assertSame('en', $user->mailLocale());
        $this->assertSame('de', $user->accountLocale());

        $user->forceFill(['locale' => 'fr'])->save();
        $this->assertSame('fr', $user->fresh()?->mailLocale());
        $this->assertSame('fr', $user->fresh()?->accountLocale());

        // A language that left the list counts as none.
        $user->forceFill(['locale' => 'xx'])->save();
        $this->assertSame('de', $user->fresh()?->accountLocale());
    }

    public function test_the_languages_of_plans_are_those_of_the_format_and_of_the_api(): void
    {
        $format = json_decode((string) file_get_contents(base_path('../spec/planer-v2.schema.json')), true, 512, JSON_THROW_ON_ERROR);
        preg_match('/^enum Locale \{(.*?)^\}/ms', (string) file_get_contents(base_path('graphql/core/settings.graphql')), $enum);
        preg_match_all('/^\s*[A-Z]+ @enum\(value: "([^"]+)"\)/m', $enum[1] ?? '', $values);

        $this->assertSame(PlanLocales::CODES, $format['$defs']['locale']['enum']);
        $this->assertSame(PlanLocales::CODES, $values[1]);
        foreach (PlanLocales::CODES as $code) {
            $this->assertTrue(app(Locales::class)->isAvailable($code));
        }
    }

    public function test_the_migration_widens_the_columns_and_goes_back_without_loss(): void
    {
        $user = User::factory()->create();
        $user->forceFill(['locale' => 'en'])->save();
        $project = Project::factory()->create(['locale' => 'en']);
        $migration = require database_path('migrations/2026_12_28_080000_widen_locale_of_users_and_projects.php');
        $values = fn (): array => [$user->fresh()?->getAttribute('locale'), $project->fresh()?->locale];
        $columns = fn (): array => array_map(
            fn (string $table): array => collect(Schema::getColumns($table))->where('name', 'locale')->map(fn (array $column): array => [$column['nullable'], trim((string) $column['default'], "'")])->first(),
            ['users', 'projects'],
        );
        $before = $columns();

        $migration->down();
        $this->assertSame(['en', 'en'], $values());
        $migration->up();

        $this->assertSame(['en', 'en'], $values());
        $this->assertSame($before, $columns());
        $this->assertSame([[true, ''], [false, 'de']], $before);
    }
}
