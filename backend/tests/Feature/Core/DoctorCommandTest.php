<?php

namespace Tests\Feature\Core;

use App\Core\Admin\Doctor;
use App\Support\RightsDefaults;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Laravel\Passport\Passport;
use Nuwave\Lighthouse\Schema\AST\ASTBuilder;
use Nuwave\Lighthouse\Schema\AST\ASTCache;
use Symfony\Component\Console\Output\BufferedOutput;
use Tests\TestCase;

/** app:doctor and the administration menu (Auftrag 46 A). */
class DoctorCommandTest extends TestCase
{
    use RefreshDatabase;

    private string $folder;

    protected function setUp(): void
    {
        parent::setUp();

        RightsDefaults::apply();

        // A throwaway folder for backups and keys: nothing of the machine is read or changed.
        $this->folder = sys_get_temp_dir().'/doctor-'.bin2hex(random_bytes(6));
        File::makeDirectory($this->folder.'/db/daily', 0700, true);
        touch($this->folder.'/db/daily/planer-1.sql.gz');

        config([
            'app.debug' => false,
            // In memory: the file of the default driver would put the tests running in parallel into maintenance.
            'app.maintenance.driver' => 'cache',
            'app.maintenance.store' => 'array',
            'admin.backup_dir' => $this->folder,
            'passport.private_key' => 'secret-private-key',
            'passport.public_key' => 'secret-public-key',
            'mail.from.address' => 'planer@example.test',
        ]);
        Cache::forever(Doctor::HEARTBEAT, now()->getTimestamp());
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->folder);

        parent::tearDown();
    }

    /** @return array{exit: int, status: string, checks: array<string, array{key: string, status: string, message: string}>, output: string} */
    private function doctor(): array
    {
        // An own buffer: the checks call a command themselves, which would take over Artisan::output().
        $buffer = new BufferedOutput;
        $exit = Artisan::call('app:doctor', ['--json' => true], $buffer);
        $output = $buffer->fetch();
        $data = json_decode($output, true, flags: JSON_THROW_ON_ERROR);

        return ['exit' => $exit, 'status' => $data['status'], 'checks' => array_column($data['checks'], null, 'key'), 'output' => $output];
    }

    public function test_a_healthy_installation_ends_with_0(): void
    {
        $result = $this->doctor();

        $troubled = array_filter($result['checks'], fn (array $check): bool => $check['status'] !== 'ok' && $check['key'] !== 'version');
        $this->assertSame([], $troubled);
        $this->assertCount(14, $result['checks']);

        // «version» needs the git folder or the build file; without them it is the only warning.
        $this->assertSame($result['checks']['version']['status'] === 'ok' ? 0 : 1, $result['exit']);
    }

    public function test_warnings_end_with_1(): void
    {
        touch($this->folder.'/db/daily/planer-1.sql.gz', now()->subHours(27)->getTimestamp());
        Cache::forever(Doctor::HEARTBEAT, now()->subHours(3)->getTimestamp());
        app()->maintenanceMode()->activate([]);

        $result = $this->doctor();

        foreach (['backup', 'scheduler', 'maintenance'] as $key) {
            $this->assertSame('warning', $result['checks'][$key]['status'], $key);
        }
        $this->assertSame(1, $result['exit']);
        $this->assertSame('warning', $result['status']);
    }

    public function test_missing_backup_and_unknown_scheduler_are_warnings(): void
    {
        config(['admin.backup_dir' => null]);
        Cache::forget(Doctor::HEARTBEAT);

        $result = $this->doctor();

        $this->assertSame('warning', $result['checks']['backup']['status']);
        $this->assertSame('warning', $result['checks']['scheduler']['status']);
    }

    public function test_errors_end_with_2(): void
    {
        DB::table('migrations')->where('id', DB::table('migrations')->max('id'))->delete();
        DB::table('functions')->delete();
        config(['mail.from.address' => null]);
        $this->app['env'] = 'production';
        config(['app.debug' => true]);

        $result = $this->doctor();

        foreach (['migrations', 'rights', 'mail', 'debug'] as $key) {
            $this->assertSame('error', $result['checks'][$key]['status'], $key);
        }
        $this->assertSame(2, $result['exit']);
        $this->assertSame('error', $result['status']);
    }

    public function test_an_unknown_environment_and_unsent_mail_are_warnings(): void
    {
        $this->app['env'] = 'somewhere';
        $this->assertSame('warning', $this->doctor()['checks']['environment']['status']);

        $this->app['env'] = 'production';
        config(['mail.default' => 'log']);
        $this->assertSame('warning', $this->doctor()['checks']['mail']['status']);
    }

    public function test_oauth_keys_are_looked_for_in_their_files(): void
    {
        config(['passport.private_key' => null, 'passport.public_key' => null]);
        Passport::loadKeysFrom($this->folder);

        try {
            $this->assertSame('error', $this->doctor()['checks']['oauth_keys']['status']);

            foreach (['private', 'public'] as $kind) {
                File::put("{$this->folder}/oauth-{$kind}.key", 'secret-key-file');
                chmod("{$this->folder}/oauth-{$kind}.key", 0644);
            }
            $this->assertSame('warning', $this->doctor()['checks']['oauth_keys']['status']);

            chmod("{$this->folder}/oauth-private.key", 0600);
            chmod("{$this->folder}/oauth-public.key", 0600);
            $this->assertSame('ok', $this->doctor()['checks']['oauth_keys']['status']);
        } finally {
            Passport::$keyPath = null;
        }
    }

    public function test_the_schema_cache_is_compared_with_the_code(): void
    {
        config(['lighthouse.schema_cache.enable' => true, 'lighthouse.schema_cache.path' => $this->folder.'/schema.php']);
        app()->forgetInstance(ASTCache::class);

        $this->assertSame('ok', $this->doctor()['checks']['schema_cache']['status']);
        $this->assertFileDoesNotExist($this->folder.'/schema.php', 'The doctor writes nothing.');

        app(ASTCache::class)->set(app(ASTBuilder::class)->build());
        $this->assertSame('ok', $this->doctor()['checks']['schema_cache']['status']);

        File::put($this->folder.'/schema.php', '<?php return [];');
        $this->assertSame('error', $this->doctor()['checks']['schema_cache']['status']);
    }

    public function test_a_failing_check_says_nothing_of_the_exception_and_no_secret_is_shown(): void
    {
        config([
            'app.key' => 'base64:'.base64_encode(str_repeat('k', 32)),
            'mail.mailers.smtp.password' => 'secret-mail-password',
            'database.connections.broken' => ['driver' => 'mysql', 'host' => '127.0.0.1', 'port' => 1, 'database' => 'secret-database', 'username' => 'secret-user', 'password' => 'secret-db-password'],
        ]);
        $default = config('database.default');
        config(['database.default' => 'broken']);

        try {
            $result = $this->doctor();
        } finally {
            config(['database.default' => $default]);
        }

        $this->assertSame('error', $result['checks']['database']['status']);
        $this->assertStringNotContainsString('secret', $result['output']);
        $this->assertStringNotContainsString((string) config('app.key'), $result['output']);
        $this->assertStringNotContainsString($this->folder, $result['output']);
    }

    public function test_the_output_names_no_path_of_the_machine(): void
    {
        $buffer = new BufferedOutput;
        Artisan::call('app:doctor', [], $buffer);

        foreach (['json' => $this->doctor()['output'], 'text' => $buffer->fetch()] as $format => $output) {
            $this->assertStringContainsString('PHP '.PHP_VERSION, $output, $format);
            $this->assertStringContainsString('pdo_', $output, $format);

            foreach ([PHP_BINARY, dirname(PHP_BINARY), base_path(), $this->folder] as $path) {
                $this->assertStringNotContainsString($path, $output, $format);
            }

            // Nothing that starts like an absolute path, whatever check it comes from.
            $this->assertDoesNotMatchRegularExpression('~(?<![\w.])/[\w.]~', $output, $format);
        }
    }

    public function test_without_json_one_marked_line_per_check(): void
    {
        $this->artisan('app:doctor')->expectsOutputToContain('✓');
    }

    public function test_the_scheduler_leaves_its_heartbeat(): void
    {
        Cache::forget(Doctor::HEARTBEAT);

        $event = collect(app(Schedule::class)->events())->first(fn ($event): bool => $event->description === 'admin-scheduler-heartbeat');
        $this->assertNotNull($event);
        $event->run(app());

        $this->assertIsInt(Cache::get(Doctor::HEARTBEAT));
    }

    public function test_the_menu_runs_the_commands_of_the_areas(): void
    {
        $this->artisan('kit')
            ->expectsChoice(__('admin.menu_choose'), 'status', ['status' => __('admin.area_status'), 'users' => __('admin.area_users'), 'quit' => __('admin.menu_quit')])
            ->expectsOutputToContain('APP_DEBUG')
            ->expectsChoice(__('admin.menu_choose'), 'quit', ['status' => __('admin.area_status'), 'users' => __('admin.area_users'), 'quit' => __('admin.menu_quit')])
            ->assertSuccessful();
    }

    public function test_the_menu_needs_a_terminal(): void
    {
        $this->artisan('kit', ['--no-interaction' => true])->assertFailed();
    }
}
