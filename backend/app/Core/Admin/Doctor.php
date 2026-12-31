<?php

namespace App\Core\Admin;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Number;
use Laravel\Passport\Passport;
use Nuwave\Lighthouse\Schema\AST\ASTBuilder;
use Nuwave\Lighthouse\Schema\AST\ASTCache;
use Symfony\Component\Finder\Finder;
use Throwable;

/**
 * The state of the installation at a glance (Auftrag 46 A). Reads only: it changes no data, no file and no account.
 */
class Doctor
{
    /** Written by the scheduler every minute (AdminServiceProvider); the only trace of its last run. */
    public const HEARTBEAT = 'admin:scheduler-heartbeat';

    private const BACKUP_MAX_HOURS = 26;

    private const SCHEDULER_MAX_HOURS = 2;

    private const LOW_DISK_BYTES = 1024 ** 3;

    private const ENVIRONMENTS = ['local', 'testing', 'staging', 'production'];

    /** @return list<Check> */
    public function run(): array
    {
        $checks = [];

        foreach ([
            'environment', 'version', 'php', 'database', 'migrations', 'rights', 'oauth_keys', 'schema_cache',
            'maintenance', 'backup', 'scheduler', 'disk', 'mail', 'debug',
        ] as $key) {
            try {
                $checks[] = $this->{str($key)->camel()->toString()}($key);
            } catch (Throwable) {
                // Never the text of the exception: a database error names the user and the host.
                $checks[] = Check::of($key, CheckStatus::Error, 'failed');
            }
        }

        return $checks;
    }

    private function environment(string $key): Check
    {
        $environment = app()->environment();
        $known = in_array($environment, self::ENVIRONMENTS, true);

        return Check::of($key, $known ? CheckStatus::Ok : CheckStatus::Warning, $known ? 'environment' : 'environment_unknown', [
            'environment' => $environment,
            'name' => (string) config('app.name'),
        ]);
    }

    private function version(string $key): Check
    {
        $version = config('build.version');
        $commit = config('build.shortSha');

        return Check::of($key, $version && $commit ? CheckStatus::Ok : CheckStatus::Warning, 'version', [
            'version' => $version ?: '?',
            'commit' => $commit ?: '?',
        ]);
    }

    private function php(string $key): Check
    {
        $supported = version_compare(PHP_VERSION, '8.5.0', '>=');
        $extensions = get_loaded_extensions();
        natcasesort($extensions);

        return Check::of($key, $supported ? CheckStatus::Ok : CheckStatus::Error, 'php', [
            'version' => PHP_VERSION,
            'extensions' => implode(', ', $extensions),
        ]);
    }

    private function database(string $key): Check
    {
        DB::connection()->getPdo();

        return Check::of($key, CheckStatus::Ok, 'database');
    }

    private function migrations(string $key): Check
    {
        $migrator = app('migrator');
        $files = $migrator->getMigrationFiles([database_path('migrations'), ...$migrator->paths()]);
        $ran = $migrator->repositoryExists() ? $migrator->getRepository()->getRan() : [];
        $open = count(array_diff(array_keys($files), $ran));

        return $open === 0
            ? Check::of($key, CheckStatus::Ok, 'migrations')
            : Check::of($key, CheckStatus::Error, 'migrations_open', ['count' => $open]);
    }

    private function rights(string $key): Check
    {
        // --check writes nothing; exit code 2 says something is missing.
        return match (Artisan::call('permissions:sync-defaults', ['--check' => true])) {
            0 => Check::of($key, CheckStatus::Ok, 'rights'),
            2 => Check::of($key, CheckStatus::Error, 'rights_missing'),
            default => Check::of($key, CheckStatus::Error, 'failed'),
        };
    }

    private function oauthKeys(string $key): Check
    {
        $status = Check::of($key, CheckStatus::Ok, 'oauth_keys');

        foreach (['private', 'public'] as $kind) {
            if (config("passport.{$kind}_key")) {
                continue;
            }

            $file = Passport::keyPath("oauth-{$kind}.key");

            if (! is_file($file)) {
                return Check::of($key, CheckStatus::Error, 'oauth_keys_missing');
            }

            clearstatcache(true, $file);

            if ((fileperms($file) & 0777) !== 0600) {
                $status = Check::of($key, CheckStatus::Warning, 'oauth_keys_open');
            }
        }

        return $status;
    }

    private function schemaCache(string $key): Check
    {
        $cache = app(ASTCache::class);

        if (! $cache->isEnabled()) {
            return Check::of($key, CheckStatus::Ok, 'schema_cache_off');
        }

        if (! is_file($cache->path())) {
            return Check::of($key, CheckStatus::Ok, 'schema_cache_empty');
        }

        $current = app(ASTBuilder::class)->build()->toArray();

        // Compared as the cache file is written.
        return (require $cache->path()) == $current
            ? Check::of($key, CheckStatus::Ok, 'schema_cache')
            : Check::of($key, CheckStatus::Error, 'schema_cache_stale');
    }

    private function maintenance(string $key): Check
    {
        return app()->isDownForMaintenance()
            ? Check::of($key, CheckStatus::Warning, 'maintenance_on')
            : Check::of($key, CheckStatus::Ok, 'maintenance_off');
    }

    private function backup(string $key): Check
    {
        $folder = $this->backupFolder();

        if ($folder === null || ! is_dir($folder.'/db')) {
            return Check::of($key, CheckStatus::Warning, 'backup_none');
        }

        $newest = 0;

        foreach (Finder::create()->files()->in($folder.'/db')->name('*.sql.gz') as $file) {
            $newest = max($newest, $file->getMTime());
        }

        if ($newest === 0) {
            return Check::of($key, CheckStatus::Warning, 'backup_none');
        }

        $hours = intdiv(max(0, now()->getTimestamp() - $newest), 3600);

        return Check::of($key, $hours > self::BACKUP_MAX_HOURS ? CheckStatus::Warning : CheckStatus::Ok, 'backup', ['hours' => $hours]);
    }

    private function scheduler(string $key): Check
    {
        $last = Cache::get(self::HEARTBEAT);

        if (! is_int($last)) {
            return Check::of($key, CheckStatus::Warning, 'scheduler_unknown');
        }

        $minutes = intdiv(max(0, now()->getTimestamp() - $last), 60);

        return Check::of($key, $minutes > self::SCHEDULER_MAX_HOURS * 60 ? CheckStatus::Warning : CheckStatus::Ok, 'scheduler', ['minutes' => $minutes]);
    }

    private function disk(string $key): Check
    {
        $free = (int) disk_free_space(base_path());
        $folder = $this->backupFolder();

        return Check::of($key, $free < self::LOW_DISK_BYTES ? CheckStatus::Warning : CheckStatus::Ok, 'disk', [
            'free' => Number::fileSize($free, 1),
            'storage' => Number::fileSize($this->size(storage_path()), 1),
            'backups' => $folder !== null && is_dir($folder) ? Number::fileSize($this->size($folder), 1) : '–',
        ]);
    }

    private function mail(string $key): Check
    {
        $mailer = (string) config('mail.default');
        $set = $mailer !== '' && config('mail.from.address') && ($mailer !== 'smtp' || config('mail.mailers.smtp.host'));

        if (! $set) {
            return Check::of($key, CheckStatus::Error, 'mail_missing');
        }

        // «log» and «array» send nothing.
        return app()->environment('production', 'staging') && in_array($mailer, ['log', 'array'], true)
            ? Check::of($key, CheckStatus::Warning, 'mail_not_sent', ['mailer' => $mailer])
            : Check::of($key, CheckStatus::Ok, 'mail');
    }

    private function debug(string $key): Check
    {
        if (! config('app.debug')) {
            return Check::of($key, CheckStatus::Ok, 'debug_off');
        }

        return app()->environment('production', 'staging')
            ? Check::of($key, CheckStatus::Error, 'debug_on_server')
            : Check::of($key, CheckStatus::Ok, 'debug_on');
    }

    /** DEPLOY_BACKUP_DIR of the environment; «~/» stands for the home folder, as in deploy/db-backup.sh. */
    private function backupFolder(): ?string
    {
        $folder = rtrim((string) config('admin.backup_dir'), '/');

        if ($folder === '') {
            return null;
        }

        return str_starts_with($folder, '~/') ? rtrim((string) getenv('HOME'), '/').substr($folder, 1) : $folder;
    }

    private function size(string $folder): int
    {
        $bytes = 0;

        foreach (Finder::create()->files()->ignoreDotFiles(false)->ignoreUnreadableDirs()->in($folder) as $file) {
            $bytes += $file->getSize();
        }

        return $bytes;
    }
}
