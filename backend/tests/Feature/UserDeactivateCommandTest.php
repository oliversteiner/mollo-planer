<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\McpTokens;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

/** app:user-deactivate (Auftrag 111): the same service and limits as in the app, with a question before it writes. */
class UserDeactivateCommandTest extends TestCase
{
    use RefreshDatabase;

    private const NAMES = ['name' => 'Tina Test', 'email' => 'tina@example.com'];

    private function user(array $attributes = []): User
    {
        return User::factory()->create([...self::NAMES, 'approved_at' => now(), ...$attributes]);
    }

    public function test_it_deactivates_and_reactivates(): void
    {
        Log::spy();
        $user = $this->user();
        McpTokens::create($user, 'Claude');

        $this->artisan('app:user-deactivate', ['user' => 'TINA@example.com'])
            ->expectsConfirmation(__('console.user_deactivate.confirm', self::NAMES), 'yes')
            ->expectsOutputToContain(__('console.user_deactivate.done', self::NAMES))
            ->assertSuccessful();
        $this->assertTrue($user->fresh()->isDeactivated());
        $this->assertSame(0, $user->tokens()->count());

        $this->artisan('app:user-deactivate', ['user' => (string) $user->id])->expectsOutputToContain('Tina Test')->assertSuccessful();

        $this->artisan('app:user-deactivate', ['user' => (string) $user->id, '--reactivate' => true])
            ->expectsConfirmation(__('console.user_deactivate.confirm_reactivate', self::NAMES), 'yes')
            ->assertSuccessful();
        $this->assertFalse($user->fresh()->isDeactivated());

        $this->artisan('app:user-deactivate', ['user' => (string) $user->id, '--reactivate' => true])
            ->expectsOutputToContain(__('console.user_deactivate.active', self::NAMES))->assertSuccessful();

        Log::shouldHaveReceived('warning')->twice()->withArgs(fn (string $message, array $context): bool => $context['by'] === 'console' && ! str_contains((string) json_encode($context), 'tina@example.com'));
    }

    public function test_no_and_no_terminal_change_nothing(): void
    {
        $user = $this->user();

        $this->artisan('app:user-deactivate', ['user' => (string) $user->id])
            ->expectsConfirmation(__('console.user_deactivate.confirm', self::NAMES), 'no')->assertFailed();
        $this->artisan('app:user-deactivate', ['user' => (string) $user->id, '--no-interaction' => true])->assertFailed();

        $this->assertFalse($user->fresh()->isDeactivated());
    }

    public function test_the_last_admin_and_an_agent_are_refused(): void
    {
        $admin = $this->user(['role' => 'admin']);
        // A deactivated second admin does not help.
        User::factory()->admin()->create()->forceFill(['deactivated_at' => now()])->save();
        $agent = User::factory()->agent()->create();

        $this->artisan('app:user-deactivate', ['user' => (string) $admin->id])
            ->expectsConfirmation(__('console.user_deactivate.confirm', self::NAMES), 'yes')
            ->expectsOutputToContain('Tina Test')
            ->assertFailed();
        $this->artisan('app:user-deactivate', ['user' => (string) $agent->id])
            ->expectsOutputToContain(__('console.user_deactivate.agent'))->assertFailed();

        $this->assertFalse($admin->fresh()->isDeactivated());
        $this->assertFalse($agent->fresh()->isDeactivated());
    }
}
