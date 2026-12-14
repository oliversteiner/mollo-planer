<?php

namespace App\Console\Commands;

use App\Support\AppSettings;
use App\Support\Billing\InvoiceNumber;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Throwable;

use function Laravel\Prompts\text;

/**
 * Cleans up an environment right after the database of another environment was restored into it (Auftrag 103, the move of
 * the planning from TEST to PROD). Everything that belongs to the old environment goes: its queue (mails and webhooks that
 * would otherwise go out from here), the second factors encrypted with its APP_KEY, passkeys bound to its domain, sessions,
 * caches and OAuth tokens signed with its key. Webhook secrets are written anew with this APP_KEY. Agent tokens, OAuth
 * clients and all planning data stay.
 *
 * Without --execute it only counts (dry run). It runs only with APP_ENV=production, or with --allow-env naming the
 * environment. After --execute it marks the database (app_settings moved_from_test_at): a second --execute would empty
 * the sessions and second factors of a running installation, so it refuses unless told so with a long switch.
 *
 * Only DB::table(): no model events, no notifications, nothing that revokes access (UserSecurity is deliberately not used).
 */
#[Signature('planer:after-move
    {--execute : Change the database (without it: dry run, nothing changes)}
    {--force : With --execute and --no-interaction: do not ask}
    {--allow-env= : Run in this environment although it is not production (dry run on TEST, tests)}
    {--old-host= : Host of the old environment: counts texts that mention it and marks OAuth redirect URIs on it}
    {--again-i-know-what-this-deletes : Run --execute although this database was already cleaned up once}')]
#[Description('After restoring the database of another environment: remove what belongs to it (queue, 2FA, passkeys, sessions, tokens)')]
class PlanerAfterMove extends Command
{
    public const MARKER = 'moved_from_test_at';

    /** Emptied completely, in this order: the queue first, so nothing of the old environment is sent from here. */
    private const EMPTIED = [
        'jobs', 'job_batches', 'failed_jobs',
        'passkeys', 'sessions', 'password_reset_tokens', 'cache', 'cache_locks',
        'oauth_access_tokens', 'oauth_refresh_tokens', 'oauth_auth_codes', 'oauth_auth_code_claims', 'oauth_device_codes',
    ];

    private const TWO_FACTOR_COLUMNS = ['two_factor_secret', 'two_factor_recovery_codes', 'two_factor_confirmed_at', 'remember_token'];

    public function handle(): int
    {
        $environment = (string) app()->environment();
        $allowed = (string) ($this->option('allow-env') ?? '');

        if ($environment !== 'production' && $allowed !== $environment) {
            $this->components->error(__('console.after_move.wrong_env', ['env' => $environment]));

            return self::FAILURE;
        }

        $execute = (bool) $this->option('execute');
        $marker = DB::table('app_settings')->where('key', self::MARKER)->value('value');

        if ($marker !== null) {
            $this->components->warn(__('console.after_move.already', ['date' => (string) json_decode((string) $marker)]));

            if ($execute && ! $this->option('again-i-know-what-this-deletes')) {
                $this->components->error(__('console.after_move.refused_again'));

                return self::FAILURE;
            }
        }

        $this->components->info($execute ? __('console.after_move.title_execute', ['env' => $environment]) : __('console.after_move.title_dry', ['env' => $environment]));

        $counts = $this->counts();
        $this->showCounts($counts, $execute);

        if ($execute) {
            if (! $this->confirmed($environment)) {
                return self::FAILURE;
            }

            try {
                $this->clean();
            } catch (Throwable $e) {
                $this->components->error(__('console.after_move.failed', ['reason' => $e::class]));

                return self::FAILURE;
            }

            // The cache store may live outside the database: empty it as well (with the database store it is empty already).
            Artisan::call('cache:clear');

            Log::warning('Environment cleaned up after a move.', [
                'command' => $this->getName(),
                'environment' => $environment,
                'counts' => $counts,
            ]);

            $this->components->info(__('console.after_move.done'));
        } elseif (array_sum($counts) === 0) {
            $this->components->info(__('console.after_move.nothing'));
        }

        $this->report();

        return self::SUCCESS;
    }

    /** @return array<string, int> what --execute changes, per point */
    private function counts(): array
    {
        $counts = [];

        foreach (self::EMPTIED as $table) {
            $counts[$table] = Schema::hasTable($table) ? DB::table($table)->count() : 0;
        }

        $counts['users.two_factor'] = DB::table('users')->where(function ($query): void {
            foreach (self::TWO_FACTOR_COLUMNS as $column) {
                $query->orWhereNotNull($column);
            }
        })->count();
        $counts['project_webhooks.secret'] = DB::table('project_webhooks')->count();

        return $counts;
    }

    /** @param  array<string, int>  $counts */
    private function showCounts(array $counts, bool $execute): void
    {
        $this->newLine();
        $this->line('  '.($execute ? __('console.after_move.will_change') : __('console.after_move.would_change')));

        foreach ($counts as $what => $count) {
            $this->components->twoColumnDetail($what, (string) $count);
        }
    }

    private function confirmed(string $environment): bool
    {
        if (! $this->input->isInteractive()) {
            if ($this->option('force')) {
                return true;
            }

            $this->components->error(__('console.after_move.needs_force'));

            return false;
        }

        $answer = text(label: __('console.after_move.confirm', ['env' => $environment]));

        if ($answer !== $environment) {
            $this->components->warn(__('console.after_move.aborted'));

            return false;
        }

        return true;
    }

    private function clean(): void
    {
        DB::transaction(function (): void {
            foreach (self::EMPTIED as $table) {
                if (Schema::hasTable($table)) {
                    DB::table($table)->delete();
                }
            }

            DB::table('users')->update(array_fill_keys(self::TWO_FACTOR_COLUMNS, null));

            // A new secret per webhook, encrypted with the APP_KEY of this environment. The old one is never read: it
            // cannot be decrypted here anyway. The other side gets the new value by hand (report below).
            foreach (DB::table('project_webhooks')->pluck('id') as $id) {
                DB::table('project_webhooks')->where('id', $id)->update([
                    'secret' => Crypt::encryptString(Str::random(48)),
                    'updated_at' => now(),
                ]);
            }

            DB::table('app_settings')->updateOrInsert(
                ['key' => self::MARKER],
                ['value' => json_encode(now()->toIso8601String()), 'created_at' => now(), 'updated_at' => now()],
            );
        });
    }

    /** What stays and what is left to do by hand. Ids, hosts and numbers only, never a secret, a name or a text. */
    private function report(): void
    {
        $oldHost = strtolower(trim((string) ($this->option('old-host') ?? '')));

        $this->section(__('console.after_move.accounts'));
        $roles = DB::table('roles')->pluck('key', 'id');
        $this->table(
            ['id', 'role', 'agent', 'password', 'mails', 'note'],
            DB::table('users')->orderBy('id')->get(['id', 'role_id', 'is_agent', 'password', 'notify_by_email', 'two_factor_confirmed_at'])
                ->map(fn ($user): array => [
                    $user->id,
                    $roles[$user->role_id] ?? '?',
                    $user->is_agent ? 'yes' : 'no',
                    empty($user->password) ? '<fg=red>NONE</>' : 'yes',
                    $user->notify_by_email ? 'yes' : 'no',
                    $user->is_agent || $user->two_factor_confirmed_at !== null ? '' : __('console.after_move.no_factor'),
                ])->all(),
        );

        $this->section(__('console.after_move.tokens'));
        $tokens = DB::table('personal_access_tokens')
            ->leftJoin('users', 'users.id', '=', 'personal_access_tokens.tokenable_id')
            ->selectRaw('sum(case when users.is_agent = 1 then 1 else 0 end) as agents, sum(case when users.is_agent = 1 then 0 else 1 end) as others, sum(case when personal_access_tokens.expires_at is null then 0 else 1 end) as expiring')
            ->first();
        $this->components->twoColumnDetail(__('console.after_move.tokens_agents'), (string) (int) ($tokens->agents ?? 0));
        $this->components->twoColumnDetail(__('console.after_move.tokens_others'), (string) (int) ($tokens->others ?? 0));
        $soon = now()->addDays(30);
        $rows = DB::table('personal_access_tokens')
            ->leftJoin('users', 'users.id', '=', 'personal_access_tokens.tokenable_id')
            ->orderBy('personal_access_tokens.tokenable_id')
            ->get(['personal_access_tokens.tokenable_id', 'users.is_agent', 'personal_access_tokens.expires_at']);
        $expiring = 0;
        $this->table(['account', 'agent', 'expires', ''], $rows->map(function ($token) use ($soon, &$expiring): array {
            $expires = $token->expires_at === null ? null : Carbon::parse((string) $token->expires_at);
            $warning = $expires !== null && $expires->lessThanOrEqualTo($soon);
            $expiring += $warning ? 1 : 0;

            return [
                $token->tokenable_id,
                $token->is_agent ? 'yes' : 'no',
                $expires?->toDateString() ?? '-',
                $warning ? '<fg=yellow>'.($expires->isPast() ? __('console.after_move.token_expired') : __('console.after_move.token_expires_soon')).'</>' : '',
            ];
        })->all());

        if ($expiring > 0) {
            $this->components->warn(__('console.after_move.tokens_warning', ['count' => $expiring]));
        }

        $this->section(__('console.after_move.oauth_clients'));
        $this->table(['id', 'name', 'revoked', 'redirect hosts'], DB::table('oauth_clients')->orderBy('created_at')->get(['id', 'name', 'revoked', 'redirect_uris'])
            ->map(function ($client) use ($oldHost): array {
                $uris = json_decode((string) $client->redirect_uris, true);
                $hosts = array_values(array_unique(array_map(fn ($uri): string => strtolower((string) (parse_url((string) $uri, PHP_URL_HOST) ?: parse_url((string) $uri, PHP_URL_SCHEME))), is_array($uris) ? $uris : [])));
                $old = $oldHost !== '' && array_filter($hosts, fn (string $host): bool => $host === $oldHost || str_ends_with($host, '.'.$oldHost)) !== [];

                return [$client->id, $client->name, $client->revoked ? 'yes' : 'no', implode(', ', $hosts).($old ? ' <fg=yellow>('.__('console.after_move.old_host').')</>' : '')];
            })->all());

        $this->section(__('console.after_move.webhooks'));
        $this->table(['project', 'kind', 'target'], DB::table('project_webhooks')->orderBy('project_id')->get(['project_id', 'kind', 'target'])
            ->map(fn ($hook): array => [
                $hook->project_id,
                $hook->kind,
                $hook->kind === 'generic' ? (string) (parse_url((string) $hook->target, PHP_URL_HOST) ?: '?') : (string) $hook->target,
            ])->all());

        $this->section(__('console.after_move.projects'));
        $tasks = DB::table('tasks')->join('todos', 'todos.id', '=', 'tasks.todo_id')->join('milestones', 'milestones.id', '=', 'todos.milestone_id')
            ->selectRaw('milestones.project_id as project_id, count(*) as n')->groupBy('milestones.project_id')->pluck('n', 'project_id');
        $this->table(['id', 'name', 'tasks', 'changed', 'deleted', 'archived', ''], DB::table('projects')->orderBy('id')->get(['id', 'name', 'updated_at', 'deleted_at', 'archived_at'])
            ->map(fn ($project): array => [
                $project->id,
                $project->name,
                (int) ($tasks[$project->id] ?? 0),
                substr((string) $project->updated_at, 0, 10),
                $project->deleted_at !== null ? 'yes' : 'no',
                $project->archived_at !== null ? 'yes' : 'no',
                preg_match('/test|abnahme|acceptance/i', (string) $project->name) === 1 ? '<fg=yellow>'.__('console.after_move.play_project').'</>' : '',
            ])->all());

        $this->section(__('console.after_move.settings'));
        $twoFactor = AppSettings::twoFactorEnabled();
        $this->components->twoColumnDetail('two_factor_enabled', $twoFactor ? 'on' : '<fg=red>off</>');

        if (! $twoFactor) {
            $this->components->warn(__('console.after_move.two_factor_off'));
        }

        $this->components->twoColumnDetail(__('console.after_move.next_invoice'), $this->nextInvoiceNumber());

        if ($oldHost !== '') {
            $this->section(__('console.after_move.old_host_texts', ['host' => $oldHost]));
            $found = $this->textsMentioning($oldHost);

            foreach ($found as $column => $count) {
                $this->components->twoColumnDetail($column, (string) $count);
            }

            if ($found === []) {
                $this->line('  '.__('console.after_move.none'));
            }
        }

        $this->section(__('console.after_move.by_hand'));

        foreach ((array) __('console.after_move.steps') as $number => $step) {
            $this->line('  '.($number + 1).'. '.$step);
        }

        $this->newLine();
        $this->components->warn(__('console.after_move.admin_hint'));
    }

    private function section(string $title): void
    {
        $this->newLine();
        $this->line('<options=bold>'.$title.'</>');
    }

    /** The number the next issued invoice gets, read without writing (InvoiceService::nextNumber writes). */
    private function nextInvoiceNumber(): string
    {
        $format = (string) (DB::table('billing_settings')->value('number_format') ?? '{YYYY}-{NNNN}');
        $year = (int) now()->year;
        $last = (int) DB::table('invoice_number_sequences')->where('year', InvoiceNumber::rangeOf($format, $year))->value('last_number');

        return InvoiceNumber::make($format, $year, $last + 1);
    }

    /**
     * Rows per text column that mention the host. Only counted: these are history (comments, descriptions) and the
     * e-mail addresses of the agent accounts, which must not be rewritten.
     *
     * @return array<string, int>
     */
    private function textsMentioning(string $host): array
    {
        $found = [];
        $skip = array_merge(self::EMPTIED, ['migrations']);

        foreach (Schema::getTableListing(schemaQualified: false) as $table) {
            if (in_array($table, $skip, true)) {
                continue;
            }

            foreach (Schema::getColumns($table) as $column) {
                if (preg_match('/char|text|json|clob/i', (string) $column['type_name']) !== 1) {
                    continue;
                }

                $count = DB::table($table)->where($column['name'], 'like', '%'.$host.'%')->count();

                if ($count > 0) {
                    $found[$table.'.'.$column['name']] = $count;
                }
            }
        }

        return $found;
    }
}
