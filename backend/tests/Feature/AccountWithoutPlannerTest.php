<?php

namespace Tests\Feature;

use App\Core\Rights\CoreRight;
use App\Enums\UserActivity;
use App\Enums\UserRole;
use App\Models\Concerns\HasPlannerRelations;
use App\Models\User;
use App\Support\McpTokens;
use App\Support\Rights;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\PersonalAccessToken;
use LogicException;
use ReflectionClass;
use ReflectionMethod;
use Tests\Fixtures\AccountOnly;
use Tests\TestCase;

/**
 * User is an account first (Auftrag 126, K3a): role, rights, tokens and the state of the account work without the
 * relations the planner adds.
 */
class AccountWithoutPlannerTest extends TestCase
{
    use RefreshDatabase;

    private function account(User $user): AccountOnly
    {
        return AccountOnly::query()->findOrFail($user->id);
    }

    public function test_the_fixture_blocks_every_relation_of_the_planner(): void
    {
        foreach ((new ReflectionClass(HasPlannerRelations::class))->getMethods() as $method) {
            $this->assertSame(
                AccountOnly::class,
                (new ReflectionMethod(AccountOnly::class, $method->getName()))->getDeclaringClass()->getName(),
                "Override {$method->getName()}() in Tests\\Fixtures\\AccountOnly.",
            );
        }

        $this->expectException(LogicException::class);
        $this->account(User::factory()->create())->projects();
    }

    public function test_the_account_is_created_and_changed(): void
    {
        $account = new AccountOnly(['name' => 'Ada', 'email' => 'ada@example.com', 'password' => 'secret-password', 'activity' => UserActivity::cases()[0]]);
        $account->save();
        $account->update(['name' => 'Ada L.']);

        $account = $account->fresh();
        $this->assertSame('Ada L.', $account->name);
        $this->assertSame(UserActivity::cases()[0], $account->activity);
        $this->assertNotNull($account->role, 'the default role of the settings');
        $this->assertFalse($account->isApproved());
        $this->assertFalse($account->hasVerifiedEmail());
        $this->assertFalse($account->isAgent());
        $this->assertFalse($account->isDeactivated());
        $this->assertNull($account->avatar_url);
        $this->assertNull($account->agentProfile);
        $this->assertCount(0, $account->passkeys);
    }

    public function test_the_role_gives_the_system_rights(): void
    {
        $admin = $this->account(User::factory()->admin()->create());
        $member = $this->account(User::factory()->role(UserRole::MITGLIED)->create());

        $this->assertTrue(Rights::allows($admin, CoreRight::USERS_MANAGE));
        $this->assertContains(CoreRight::USERS_MANAGE, Rights::rightsOf($admin));
        $this->assertFalse(Rights::allows($member, CoreRight::USERS_MANAGE));

        $member->update(['role' => UserRole::ADMIN]);
        $this->assertTrue(Rights::allows($member->fresh(), CoreRight::USERS_MANAGE));
    }

    public function test_tokens_are_made_and_revoked(): void
    {
        $account = $this->account(User::factory()->agent()->create());

        $token = McpTokens::createForAgent($account, 'Laptop');
        $found = PersonalAccessToken::findToken($token->plainTextToken);
        $this->assertSame($account->id, $found?->tokenable?->getKey());
        $this->assertInstanceOf(User::class, $found->tokenable);

        $this->assertNotNull(McpTokens::revoke($account, $token->accessToken->getKey()));
        McpTokens::createForAgent($account, 'Desktop');
        $this->assertSame(1, McpTokens::revokeAll($account));
        $this->assertSame(0, $account->tokens()->count());
    }
}
