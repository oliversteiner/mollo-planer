<?php

namespace Tests\Feature;

use App\Http\Middleware\EnsureStrongAuthentication;
use App\Models\User;
use App\Support\StrongAuthentication;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful;
use Nuwave\Lighthouse\Http\Middleware\AttemptAuthentication;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class StrongAuthenticationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // A plain route behind the same lock, independent of the schema.
        Route::middleware(['web', EnsureStrongAuthentication::class])
            ->get('/_test/strong', fn () => 'ok');
    }

    public function test_graphql_route_uses_sanctum_and_the_lock_after_authentication(): void
    {
        $middleware = config('lighthouse.route.middleware');

        $this->assertSame(['sanctum'], config('lighthouse.guards'));
        $this->assertContains(EnsureFrontendRequestsAreStateful::class, $middleware);
        $this->assertGreaterThan(
            array_search(AttemptAuthentication::class, $middleware, true),
            array_search(EnsureStrongAuthentication::class, $middleware, true),
        );
    }

    public function test_query_limits_are_set(): void
    {
        $this->assertGreaterThan(0, config('lighthouse.security.max_query_depth'));
        $this->assertGreaterThan(0, config('lighthouse.security.max_query_complexity'));
    }

    /**
     * Introspection (the whole schema) is off in production unless
     * LIGHTHOUSE_SECURITY_DISABLE_INTROSPECTION says otherwise.
     */
    #[TestWith(['production', true])]
    #[TestWith(['staging', true])]
    #[TestWith(['local', false])]
    public function test_introspection_is_disabled_on_the_servers_only(string $environment, bool $disabled): void
    {
        $original = $_SERVER['APP_ENV'] ?? null;
        $_SERVER['APP_ENV'] = $environment;

        try {
            $config = require config_path('lighthouse.php');
        } finally {
            if ($original === null) {
                unset($_SERVER['APP_ENV']);
            } else {
                $_SERVER['APP_ENV'] = $original;
            }
        }

        $this->assertSame($disabled, (bool) $config['security']['disable_introspection']);
    }

    public function test_user_without_any_factor_is_sent_to_setup(): void
    {
        $this->actingAs(User::factory()->create(), 'sanctum')
            ->postJson('/api', ['query' => '{ me { id } }'])
            ->assertForbidden()
            ->assertJsonPath('errors.0.extensions.code', EnsureStrongAuthentication::CODE_SETUP_REQUIRED);
    }

    public function test_user_with_authenticator_app_must_use_it(): void
    {
        $user = User::factory()->create(['two_factor_confirmed_at' => now()]);

        $this->actingAs($user, 'sanctum')
            ->postJson('/api', ['query' => '{ me { id } }'])
            ->assertForbidden()
            ->assertJsonPath('errors.0.extensions.code', EnsureStrongAuthentication::CODE_STRONG_AUTH_REQUIRED);
    }

    public function test_user_with_passkey_must_use_it(): void
    {
        $user = User::factory()->create();
        DB::table('passkeys')->insert([
            'user_id' => $user->id,
            'name' => 'Laptop',
            'credential_id' => 'test-credential',
            'credential' => json_encode([]),
        ]);

        $this->actingAs($user, 'sanctum')
            ->postJson('/api', ['query' => '{ me { id } }'])
            ->assertForbidden()
            ->assertJsonPath('errors.0.extensions.code', EnsureStrongAuthentication::CODE_STRONG_AUTH_REQUIRED);
    }

    public function test_strongly_authenticated_session_passes(): void
    {
        $user = User::factory()->create(['two_factor_confirmed_at' => now()]);

        $this->actingAs($user)
            ->withSession([StrongAuthentication::SESSION_KEY => (string) $user->id])
            ->get('/_test/strong')
            ->assertOk();
    }

    public function test_strong_login_older_than_the_upper_limit_must_be_repeated(): void
    {
        config(['auth.strong_max_age_days' => 30]);
        $user = User::factory()->create(['two_factor_confirmed_at' => now()]);

        $this->actingAs($user)
            ->withSession([
                StrongAuthentication::SESSION_KEY => (string) $user->id,
                StrongAuthentication::SESSION_TIME => time() - 31 * 86400,
            ])
            ->get('/_test/strong')
            ->assertForbidden();
    }

    public function test_strong_login_younger_than_the_upper_limit_passes(): void
    {
        config(['auth.strong_max_age_days' => 30]);
        $user = User::factory()->create(['two_factor_confirmed_at' => now()]);

        $this->actingAs($user)
            ->withSession([
                StrongAuthentication::SESSION_KEY => (string) $user->id,
                StrongAuthentication::SESSION_TIME => time() - 29 * 86400,
            ])
            ->get('/_test/strong')
            ->assertOk();
    }

    public function test_the_upper_limit_is_configurable_and_zero_means_no_limit(): void
    {
        $user = User::factory()->create(['two_factor_confirmed_at' => now()]);
        $session = [
            StrongAuthentication::SESSION_KEY => (string) $user->id,
            StrongAuthentication::SESSION_TIME => time() - 8 * 86400,
        ];

        config(['auth.strong_max_age_days' => 7]);
        $this->actingAs($user)->withSession($session)->get('/_test/strong')->assertForbidden();

        config(['auth.strong_max_age_days' => 0]);
        $this->actingAs($user)->withSession($session)->get('/_test/strong')->assertOk();
    }

    public function test_the_defaults_are_seven_days_of_session_and_thirty_days_upper_limit(): void
    {
        // A local .env may override the values, so the template and the file default are read as text.
        $template = file_get_contents(base_path('.env.example'));
        $this->assertStringContainsString("\nSESSION_LIFETIME=10080\n", $template);
        $this->assertStringContainsString("\nAUTH_STRONG_MAX_AGE_DAYS=30\n", $template);
        $this->assertStringContainsString("env('SESSION_LIFETIME', 10080)", file_get_contents(config_path('session.php')));
        $this->assertStringContainsString("env('AUTH_STRONG_MAX_AGE_DAYS', 30)", file_get_contents(config_path('auth.php')));
    }

    public function test_mark_only_counts_for_the_user_it_was_set_for(): void
    {
        $other = User::factory()->create();

        $this->actingAs(User::factory()->create(['two_factor_confirmed_at' => now()]))
            ->withSession([StrongAuthentication::SESSION_KEY => (string) $other->id])
            ->get('/_test/strong')
            ->assertForbidden();
    }

    public function test_session_without_mark_is_blocked(): void
    {
        $this->actingAs(User::factory()->create())
            ->get('/_test/strong')
            ->assertForbidden();
    }

    public function test_guests_pass_the_lock(): void
    {
        $this->get('/_test/strong')->assertOk();
    }

    public function test_error_message_is_translated(): void
    {
        foreach (['de', 'en'] as $locale) {
            app()->setLocale($locale);

            foreach ([EnsureStrongAuthentication::CODE_SETUP_REQUIRED, EnsureStrongAuthentication::CODE_STRONG_AUTH_REQUIRED] as $code) {
                $key = 'graphql.'.strtolower($code);
                $this->assertNotSame($key, __($key), "{$locale}: {$key}");
            }
        }
    }
}
