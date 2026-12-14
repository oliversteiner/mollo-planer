<?php

namespace Tests\Feature;

use App\Console\Commands\PlanerAfterMove;
use App\Models\Comment;
use App\Models\Project;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\PendingCommand;
use Laravel\Sanctum\PersonalAccessToken;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

/** Auftrag 103: clean-up after the database of TEST was restored on PROD. */
#[Group('mariadb')]
class PlanerAfterMoveCommandTest extends TestCase
{
    use RefreshDatabase;

    private const OLD_SECRET = 'webhook-secret-of-test';

    private User $person;

    private User $agent;

    private string $agentToken;

    private Project $project;

    protected function setUp(): void
    {
        parent::setUp();

        $this->person = User::factory()->create([
            'email' => 'person@example.com',
            'two_factor_secret' => 'cipher-of-test',
            'two_factor_recovery_codes' => 'codes-of-test',
            'two_factor_confirmed_at' => now(),
            'remember_token' => 'remember',
        ]);
        $this->agent = User::factory()->create(['email' => 'agent@agent.example', 'is_agent' => true]);
        $this->agentToken = $this->agent->createToken('mcp')->plainTextToken;

        $this->project = Project::factory()->withMember($this->person)->create(['name' => 'Real project']);
        Comment::factory()->create(['user_id' => $this->person->id]);

        DB::table('passkeys')->insert(['user_id' => $this->person->id, 'name' => 'Mac', 'credential_id' => 'c1', 'credential' => '{}', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('sessions')->insert(['id' => 's1', 'user_id' => $this->person->id, 'payload' => 'x', 'last_activity' => time()]);
        DB::table('jobs')->insert(['queue' => 'default', 'payload' => '{}', 'attempts' => 0, 'available_at' => time(), 'created_at' => time()]);
        DB::table('failed_jobs')->insert(['uuid' => 'u1', 'connection' => 'database', 'queue' => 'default', 'payload' => '{}', 'exception' => 'x', 'failed_at' => now()]);
        DB::table('cache')->insert(['key' => 'limiter', 'value' => '1', 'expiration' => time() + 60]);
        DB::table('password_reset_tokens')->insert(['email' => 'person@example.com', 'token' => 't', 'created_at' => now()]);
        DB::table('oauth_clients')->insert(['id' => '9f1c2d3e-0000-4000-8000-000000000001', 'name' => 'Connector', 'redirect_uris' => '["https://old.example.test/callback"]', 'grant_types' => '["authorization_code"]', 'revoked' => false, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('oauth_access_tokens')->insert(['id' => 'a1', 'user_id' => $this->person->id, 'client_id' => '9f1c2d3e-0000-4000-8000-000000000001', 'revoked' => false, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('project_webhooks')->insert(['project_id' => $this->project->id, 'kind' => 'generic', 'target' => 'https://hooks.example.org/in', 'secret' => self::OLD_SECRET, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function execute(array $options = []): PendingCommand
    {
        return $this->artisan('planer:after-move', ['--allow-env' => 'testing', '--execute' => true, ...$options])
            ->expectsQuestion(__('console.after_move.confirm', ['env' => 'testing']), 'testing');
    }

    public function test_the_dry_run_counts_and_changes_nothing(): void
    {
        $this->artisan('planer:after-move', ['--allow-env' => 'testing'])
            ->expectsOutputToContain(__('console.after_move.title_dry', ['env' => 'testing']))
            ->assertSuccessful();

        $this->assertSame(1, DB::table('jobs')->count());
        $this->assertSame(1, DB::table('passkeys')->count());
        $this->assertNotNull($this->person->fresh()->two_factor_secret);
        $this->assertSame(self::OLD_SECRET, DB::table('project_webhooks')->value('secret'));
        $this->assertNull(DB::table('app_settings')->where('key', PlanerAfterMove::MARKER)->value('value'));
    }

    public function test_it_refuses_outside_production_without_allow_env(): void
    {
        $this->artisan('planer:after-move', ['--execute' => true, '--force' => true, '--no-interaction' => true])
            ->expectsOutputToContain('APP_ENV=production')
            ->assertFailed();

        $this->assertSame(1, DB::table('jobs')->count());
        $this->assertSame(1, DB::table('sessions')->count());
    }

    public function test_execute_removes_what_belongs_to_the_old_environment_and_keeps_the_rest(): void
    {
        Notification::fake();
        Log::spy();

        $this->execute()->expectsOutputToContain(__('console.after_move.done'))->assertSuccessful();

        foreach (['jobs', 'failed_jobs', 'passkeys', 'sessions', 'password_reset_tokens', 'oauth_access_tokens'] as $table) {
            $this->assertSame(0, DB::table($table)->count(), $table);
        }
        $this->assertSame(0, DB::table('cache')->where('key', 'limiter')->count());

        $person = DB::table('users')->find($this->person->id);
        $this->assertNull($person->two_factor_secret);
        $this->assertNull($person->two_factor_recovery_codes);
        $this->assertNull($person->two_factor_confirmed_at);
        $this->assertNull($person->remember_token);
        $this->assertNotEmpty($person->password);
        $this->assertSame('person@example.com', $person->email);

        $this->assertNotNull(Project::find($this->project->id));
        $this->assertSame(1, Comment::query()->count());
        $this->assertSame(1, DB::table('oauth_clients')->count());

        $secret = (string) DB::table('project_webhooks')->value('secret');
        $this->assertNotSame(self::OLD_SECRET, $secret);
        $this->assertSame(48, strlen(Crypt::decryptString($secret)));

        $this->assertNotNull(DB::table('app_settings')->where('key', PlanerAfterMove::MARKER)->value('value'));
        Notification::assertNothingSent();
        Log::shouldHaveReceived('warning')->withArgs(fn (string $message, array $context): bool => ($context['command'] ?? null) === 'planer:after-move'
            && ! str_contains((string) json_encode($context), self::OLD_SECRET)
            && ! str_contains((string) json_encode($context), 'person@example.com'));
    }

    public function test_the_agent_token_stays_valid(): void
    {
        $this->execute()->assertSuccessful();

        $this->assertSame(1, DB::table('personal_access_tokens')->count());
        $this->assertTrue(PersonalAccessToken::findToken($this->agentToken)?->tokenable?->is($this->agent));
    }

    public function test_a_second_execute_is_refused_and_the_dry_run_still_works(): void
    {
        $this->execute()->assertSuccessful();
        DB::table('sessions')->insert(['id' => 's2', 'user_id' => $this->person->id, 'payload' => 'x', 'last_activity' => time()]);

        $this->artisan('planer:after-move', ['--allow-env' => 'testing', '--execute' => true])
            ->expectsOutputToContain('--again-i-know-what-this-deletes')
            ->assertFailed();
        $this->assertSame(1, DB::table('sessions')->count());

        $this->artisan('planer:after-move', ['--allow-env' => 'testing'])->assertSuccessful();
        $this->execute(['--again-i-know-what-this-deletes' => true])->assertSuccessful();
        $this->assertSame(0, DB::table('sessions')->count());
    }

    public function test_a_wrong_answer_or_no_terminal_without_force_changes_nothing(): void
    {
        $this->artisan('planer:after-move', ['--allow-env' => 'testing', '--execute' => true])
            ->expectsQuestion(__('console.after_move.confirm', ['env' => 'testing']), 'production')
            ->assertFailed();
        $this->artisan('planer:after-move', ['--allow-env' => 'testing', '--execute' => true, '--no-interaction' => true])
            ->expectsOutputToContain('--force')
            ->assertFailed();

        $this->assertSame(1, DB::table('jobs')->count());
        $this->assertNull(DB::table('app_settings')->where('key', PlanerAfterMove::MARKER)->value('value'));
    }

    public function test_the_output_names_hosts_and_ids_but_no_secret(): void
    {
        $this->artisan('planer:after-move', ['--allow-env' => 'testing', '--old-host' => 'example.test'])
            ->expectsOutputToContain('hooks.example.org')
            ->expectsOutputToContain(__('console.after_move.old_host'))
            ->doesntExpectOutputToContain(self::OLD_SECRET)
            ->doesntExpectOutputToContain('cipher-of-test')
            ->assertSuccessful();
    }

    public function test_tokens_expiring_within_30_days_are_warned(): void
    {
        $soon = User::factory()->create(['is_agent' => true]);
        $later = User::factory()->create(['is_agent' => true]);
        $soon->createToken('mcp', ['*'], now()->addDays(10));
        $later->createToken('mcp', ['*'], now()->addDays(60));

        $this->artisan('planer:after-move', ['--allow-env' => 'testing'])
            ->expectsOutputToContain(now()->addDays(10)->toDateString())
            ->expectsOutputToContain(now()->addDays(60)->toDateString())
            ->expectsOutputToContain(__('console.after_move.tokens_warning', ['count' => 1]))
            ->assertSuccessful();
    }

    public function test_deleted_and_archived_projects_are_marked(): void
    {
        Project::factory()->create(['name' => 'Gone project', 'deleted_at' => now()]);
        Project::factory()->create(['name' => 'Old project', 'archived_at' => now()]);

        $output = $this->reportOutput();

        $this->assertMatchesRegularExpression('/Gone project\s*\|[^|]*\|[^|]*\|\s*yes\s*\|\s*no\s*\|/', $output);
        $this->assertMatchesRegularExpression('/Old project\s*\|[^|]*\|[^|]*\|\s*no\s*\|\s*yes\s*\|/', $output);
        $this->assertMatchesRegularExpression('/Real project\s*\|[^|]*\|[^|]*\|\s*no\s*\|\s*no\s*\|/', $output);
    }

    private function reportOutput(): string
    {
        Artisan::call('planer:after-move', ['--allow-env' => 'testing', '--no-interaction' => true]);

        return Artisan::output();
    }
}
