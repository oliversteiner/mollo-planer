<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\UserInvited;
use App\Notifications\VerifyRegistrationEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class CreateUserCommandTest extends TestCase
{
    use RefreshDatabase;

    private const EMAIL = 'tina@example.com';

    private const PASSWORD = 'correct-horse-battery-staple';

    public function test_creates_a_member_with_an_invitation_by_default_and_logs_it(): void
    {
        Notification::fake();
        Log::spy();

        $this->artisan('app:create-user', ['name' => 'Tina Test', 'email' => self::EMAIL, '--no-interaction' => true])->assertSuccessful();

        $user = User::where('email', self::EMAIL)->firstOrFail();
        $this->assertSame('mitglied', $user->role?->key);
        $this->assertNotNull($user->email_verified_at);
        $this->assertNotNull($user->approved_at);
        Notification::assertSentTo($user, UserInvited::class);
        Log::shouldHaveReceived('warning')->once()->withArgs(fn (string $message, array $context): bool => $context['action'] === 'create-user'
            && $context['user_id'] === $user->id
            && ! str_contains(json_encode($context), self::EMAIL));
    }

    public function test_a_role_can_be_chosen_and_an_admin_gets_a_warning(): void
    {
        Notification::fake();

        $this->artisan('app:create-user', ['name' => 'Lea Lesend', 'email' => self::EMAIL, '--role' => 'lesend'])->assertSuccessful();
        $this->assertSame('lesend', User::where('email', self::EMAIL)->firstOrFail()->role?->key);

        $this->artisan('app:create-user', ['name' => 'Ada Admin', 'email' => 'ada@example.com', '--role' => 'admin'])
            ->expectsOutputToContain(__('console.create_user.admin_warning', ['email' => 'ada@example.com']))
            ->assertSuccessful();
        $this->assertSame('admin', User::where('email', 'ada@example.com')->firstOrFail()->role?->key);
    }

    public function test_password_and_verified_make_a_test_account_without_any_mail(): void
    {
        Notification::fake();

        $this->artisan('app:create-user', ['name' => 'Tina Test', 'email' => self::EMAIL, '--password' => true, '--verified' => true])
            ->expectsQuestion(__('console.create_user.password'), self::PASSWORD)
            ->expectsQuestion(__('console.create_user.password_confirmation'), self::PASSWORD)
            ->doesntExpectOutputToContain(self::PASSWORD)
            ->assertSuccessful();

        $user = User::where('email', self::EMAIL)->firstOrFail();
        $this->assertTrue(Hash::check(self::PASSWORD, $user->password));
        $this->assertNotNull($user->email_verified_at);
        $this->assertNotNull($user->approved_at);
        Notification::assertNothingSent();
    }

    public function test_a_password_without_verified_waits_for_the_mail_and_the_release(): void
    {
        Notification::fake();

        $this->artisan('app:create-user', ['name' => 'Tina Test', 'email' => self::EMAIL, '--password' => true])
            ->expectsQuestion(__('console.create_user.password'), self::PASSWORD)
            ->expectsQuestion(__('console.create_user.password_confirmation'), self::PASSWORD)
            ->assertSuccessful();

        $user = User::where('email', self::EMAIL)->firstOrFail();
        $this->assertNull($user->email_verified_at);
        $this->assertNull($user->approved_at);
        Notification::assertSentTo($user, VerifyRegistrationEmail::class);
    }

    public function test_every_refusal_changes_nothing(): void
    {
        Notification::fake();
        User::factory()->create(['email' => 'taken@example.com']);

        $cases = [
            'agent role' => ['name' => 'Tina Test', 'email' => self::EMAIL, '--role' => 'agent'],
            'unknown role' => ['name' => 'Tina Test', 'email' => self::EMAIL, '--role' => 'gibtsnicht'],
            'agent name' => ['name' => 'Tina Test', 'email' => 'tina@agent.invalid'],
            'taken address' => ['name' => 'Tina Test', 'email' => 'taken@example.com'],
            'bad address' => ['name' => 'Tina Test', 'email' => 'keine-adresse'],
            'language' => ['name' => 'Tina Test', 'email' => self::EMAIL, '--locale' => 'fr'],
            'verified without password' => ['name' => 'Tina Test', 'email' => self::EMAIL, '--verified' => true],
            'password without a terminal' => ['name' => 'Tina Test', 'email' => self::EMAIL, '--password' => true, '--no-interaction' => true],
        ];

        foreach ($cases as $label => $arguments) {
            $this->artisan('app:create-user', $arguments)->assertFailed();
            $this->assertSame(1, User::count(), $label);
        }

        Notification::assertNothingSent();
    }
}
