<?php

namespace Tests;

use Illuminate\Support\ConfigurationUrlParser;
use RuntimeException;

/**
 * The tests may only use a throwaway database (Auftrag 171): SQLite in memory, or the test database of the
 * composer scripts test:mariadb*. There is no way to switch this off. TestCase asks before the first query, so a
 * wrong setting stops the test before migrate:fresh can empty a real database.
 */
final class DatabaseGuard
{
    /** Driver => database. A parallel run adds its own suffix later, to exactly this name. */
    private const ALLOWED = ['sqlite' => ':memory:', 'mariadb' => 'molloplaner_test'];

    /**
     * Reads the settings only, it never connects.
     *
     * @param  array{default?: string|null, connections?: array<string, array<string, mixed>>}  $config  config('database')
     */
    public static function check(array $config): void
    {
        $name = (string) ($config['default'] ?? '');

        // Like the connection itself: a url wins over driver and database. Never shown, it can hold a password.
        $connection = (new ConfigurationUrlParser)->parseConfiguration($config['connections'][$name] ?? []);
        $driver = (string) ($connection['driver'] ?? '');
        $database = (string) ($connection['database'] ?? '');

        if ((self::ALLOWED[$driver] ?? null) !== $database) {
            throw new RuntimeException(
                "Test would touch a real database: connection «{$name}», driver «{$driver}», database «{$database}». "
                .'Run the tests only with the composer scripts (docs/tests-lokal.md).'
            );
        }
    }
}
