<?php

namespace Tests\Unit;

use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\DatabaseGuard;
use Tests\TestCase;

/** The tests never use a real database (Auftrag 171). Nothing here connects to one: the guard reads settings only. */
class DatabaseGuardTest extends TestCase
{
    public function test_this_run_uses_a_throwaway_database(): void
    {
        $this->assertContains([DB::connection()->getDriverName(), DB::connection()->getDatabaseName()], [
            ['sqlite', ':memory:'],
            ['mariadb', 'molloplaner_test'],
        ]);
    }

    /** @param  array<string, mixed>  $connection */
    #[DataProvider('throwawayDatabases')]
    public function test_a_throwaway_database_passes(array $connection): void
    {
        $this->expectNotToPerformAssertions();

        DatabaseGuard::check(['default' => 'any', 'connections' => ['any' => $connection]]);
    }

    /** @return array<string, array{array<string, mixed>}> */
    public static function throwawayDatabases(): array
    {
        return [
            'SQLite in memory' => [['driver' => 'sqlite', 'url' => '', 'database' => ':memory:']],
            'the MariaDB test database' => [['driver' => 'mariadb', 'url' => null, 'database' => 'molloplaner_test']],
        ];
    }

    /** @param  array<string, mixed>  $connection */
    #[DataProvider('realDatabases')]
    public function test_any_other_database_stops_the_test(array $connection): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Test would touch a real database');

        DatabaseGuard::check(['default' => 'any', 'connections' => ['any' => $connection]]);
    }

    /** @return array<string, array{array<string, mixed>}> */
    public static function realDatabases(): array
    {
        return [
            'a SQLite file' => [['driver' => 'sqlite', 'database' => '/srv/app/database.sqlite']],
            'a development database' => [['driver' => 'mariadb', 'database' => 'molloplaner']],
            'a name that only starts like the test database' => [['driver' => 'mariadb', 'database' => 'molloplaner_test_copy']],
            'another driver' => [['driver' => 'mysql', 'database' => 'molloplaner_test']],
            'a url that wins over a harmless database' => [['driver' => 'sqlite', 'database' => ':memory:', 'url' => 'mariadb://user@127.0.0.1/molloplaner']],
            'no database' => [['driver' => 'mariadb']],
            'an unknown connection' => [[]],
        ];
    }

    public function test_the_message_shows_no_password_of_a_url(): void
    {
        try {
            DatabaseGuard::check(['default' => 'any', 'connections' => ['any' => ['driver' => 'mariadb', 'url' => 'mariadb://someone:hidden-word@127.0.0.1/real']]]);
            $this->fail('The guard let a real database pass.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('«real»', $exception->getMessage());
            $this->assertStringNotContainsString('hidden-word', $exception->getMessage());
        }
    }

    public function test_the_guard_runs_before_a_test_can_migrate(): void
    {
        // The guard sits in refreshApplication(), which Laravel calls before the traits (RefreshDatabase and others).
        $server = $_SERVER['DB_DATABASE'] ?? null;
        $_SERVER['DB_DATABASE'] = '/nowhere/real.sqlite';

        try {
            $this->refreshApplication();
            $this->fail('The guard let a real database pass.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('Test would touch a real database', $exception->getMessage());
        } finally {
            if ($server === null) {
                unset($_SERVER['DB_DATABASE']);
            } else {
                $_SERVER['DB_DATABASE'] = $server;
            }
            $this->refreshApplication();
        }
    }
}
