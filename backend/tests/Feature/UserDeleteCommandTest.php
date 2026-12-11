<?php

namespace Tests\Feature;

use App\Enums\ProjectRole;
use App\Models\Comment;
use App\Models\Project;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

class UserDeleteCommandTest extends TestCase
{
    use RefreshDatabase;

    private function user(array $attributes = []): User
    {
        return User::factory()->create(['name' => 'Tina Test', 'email' => 'tina@example.com', 'role' => 'mitglied', 'approved_at' => now(), ...$attributes]);
    }

    public function test_it_shows_the_account_asks_for_the_address_and_deletes(): void
    {
        Log::spy();
        $user = $this->user();
        $project = Project::factory()->withMember($user, ProjectRole::MEMBER)->create(['name' => 'Spielprojekt']);

        $this->artisan('app:user-delete', ['user' => 'tina@example.com'])
            ->expectsOutputToContain('tina@example.com')
            ->expectsQuestion(__('console.user_delete.confirm', ['email' => 'tina@example.com']), 'TINA@example.com')
            ->expectsOutputToContain(__('console.user_delete.done', ['name' => 'Tina Test']))
            ->assertSuccessful();

        $this->assertNull(User::find($user->id));
        $this->assertNotNull(Project::find($project->id));
        Log::shouldHaveReceived('warning')->once()->withArgs(fn (string $message, array $context): bool => $context['action'] === 'delete' && ! str_contains(json_encode($context), 'tina@example.com'));
    }

    public function test_a_wrong_address_deletes_nothing(): void
    {
        $user = $this->user();

        $this->artisan('app:user-delete', ['user' => (string) $user->id])
            ->expectsQuestion(__('console.user_delete.confirm', ['email' => 'tina@example.com']), 'anderer@example.com')
            ->assertFailed();

        $this->assertNotNull($user->fresh());
    }

    public function test_without_a_terminal_it_deletes_only_with_force(): void
    {
        $user = $this->user();

        $this->artisan('app:user-delete', ['user' => (string) $user->id, '--no-interaction' => true])->assertFailed();
        $this->assertNotNull($user->fresh());

        $this->artisan('app:user-delete', ['user' => (string) $user->id, '--force' => true, '--no-interaction' => true])->assertSuccessful();
        $this->assertNull(User::find($user->id));
    }

    public function test_what_the_account_made_is_handled_like_in_the_app(): void
    {
        $user = $this->user();
        $comment = Comment::factory()->create(['user_id' => $user->id]);

        $this->artisan('app:user-delete', ['user' => (string) $user->id, '--force' => true])->assertSuccessful();

        // Comments keep their text and lose the author (nullOnDelete), as after deleteUser.
        $this->assertNotNull($comment->fresh());
        $this->assertNull($comment->fresh()->user_id);
    }

    public function test_the_refusals_change_nothing(): void
    {
        $lastAdmin = $this->user(['role' => 'admin', 'email' => 'admin@example.com']);
        $agent = $this->user(['email' => 'bot@agent.invalid', 'is_agent' => true]);
        $holder = $this->user(['email' => 'holder@example.com']);
        Project::factory()->withMember($holder, ProjectRole::OWNER)->create(['name' => 'Nur ich']);

        $this->artisan('app:user-delete', ['user' => 'admin@example.com', '--force' => true])->assertFailed();
        $this->artisan('app:user-delete', ['user' => 'bot@agent.invalid', '--force' => true])
            ->expectsOutputToContain(__('console.user_delete.agent'))->assertFailed();
        $this->artisan('app:user-delete', ['user' => 'holder@example.com', '--force' => true])
            ->expectsOutputToContain('Nur ich')->assertFailed();
        $this->artisan('app:user-delete', ['user' => 'gibt-es-nicht@example.com', '--force' => true])->assertFailed();

        $this->assertNotNull($lastAdmin->fresh());
        $this->assertNotNull($agent->fresh());
        $this->assertNotNull($holder->fresh());
    }
}
