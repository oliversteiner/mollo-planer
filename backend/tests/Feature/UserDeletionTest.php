<?php

namespace Tests\Feature;

use App\Enums\ProjectRole;
use App\Models\Comment;
use App\Models\Project;
use App\Models\User;
use App\Services\UserAvatar;
use App\Services\UserDeletion;
use App\Support\McpTokens;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\TestCase;

/**
 * Deleting an account (Auftrag 126, K3b): the loss paths, and the part the planner takes through AccountHoldings.
 */
class UserDeletionTest extends TestCase
{
    use RefreshDatabase;

    private const AVATAR = 'avatars/tina.webp';

    private function userWithData(): User
    {
        Storage::fake(UserAvatar::DISK);
        Storage::disk(UserAvatar::DISK)->put(self::AVATAR, 'image');

        $user = User::factory()->create(['role' => 'mitglied', 'approved_at' => now()]);
        $user->forceFill(['avatar_path' => self::AVATAR])->save();
        McpTokens::create($user, 'Claude');

        return $user;
    }

    public function test_a_failure_in_the_middle_of_deleting_changes_nothing(): void
    {
        $user = $this->userWithData();
        $comment = Comment::factory()->create(['user_id' => $user->id]);
        // Registered after the observer: the tokens are already gone when this fails.
        User::deleted(fn () => throw new RuntimeException('broken half way'));

        try {
            app(UserDeletion::class)->delete($user);
            $this->fail('The deletion should have failed.');
        } catch (RuntimeException $exception) {
            $this->assertSame('broken half way', $exception->getMessage());
        }

        $this->assertNotNull(User::find($user->id));
        $this->assertSame(1, $user->tokens()->count());
        $this->assertSame($user->id, $comment->fresh()?->user_id);
        Storage::disk(UserAvatar::DISK)->assertExists(self::AVATAR);
    }

    public function test_deleting_twice_does_no_harm(): void
    {
        $user = $this->userWithData();
        $stale = User::findOrFail($user->id);
        $other = User::factory()->create();
        McpTokens::create($other, 'Claude');

        $deletion = app(UserDeletion::class);
        $deletion->delete($user);
        $deletion->delete($user);
        $deletion->delete($stale);

        $this->assertNull(User::find($user->id));
        $this->assertSame(1, $other->tokens()->count());
        Storage::disk(UserAvatar::DISK)->assertMissing(self::AVATAR);
    }

    public function test_the_planner_takes_part_through_the_holdings(): void
    {
        $user = $this->userWithData();
        Project::factory()->withMember($user, ProjectRole::OWNER)->create(['name' => 'Nur ich']);
        Comment::factory()->create(['user_id' => $user->id]);

        $deletion = app(UserDeletion::class);

        $this->assertStringContainsString('Nur ich', (string) $deletion->refusal($user));
        $this->assertSame(1, $deletion->contentOf($user)['projects']);
        $this->assertSame(1, $deletion->contentOf($user)['comments']);
    }

    public function test_an_app_without_holdings_keeps_only_the_rules_of_the_account(): void
    {
        $user = $this->userWithData();
        Project::factory()->withMember($user, ProjectRole::OWNER)->create();
        $admin = User::factory()->create(['role' => 'admin', 'approved_at' => now()]);

        $deletion = new UserDeletion([]);

        $this->assertNull($deletion->refusal($user));
        $this->assertSame([], $deletion->contentOf($user));
        $this->assertNotNull($deletion->refusal($admin));
    }
}
