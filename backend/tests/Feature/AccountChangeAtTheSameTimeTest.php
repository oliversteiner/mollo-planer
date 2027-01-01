<?php

namespace Tests\Feature;

use App\Core\Rights\CoreRight;
use App\Models\Role;
use App\Models\RoleFunction;
use App\Models\User;
use App\Policies\UserPolicy;
use App\Services\AccountChange;
use App\Services\UserDeletion;
use App\Support\Rights;
use App\Support\StrongAuthentication;
use Closure;
use Illuminate\Database\Connection;
use Illuminate\Database\Events\TransactionCommitting;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Nuwave\Lighthouse\Testing\MakesGraphQLRequests;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Tests\Concerns\CommittedData;
use Tests\TestCase;

/**
 * Two admins who demote, delete or deactivate each other at the same moment (Auftrag 173): whatever overtakes what, an
 * active admin is left. The other request finishes just before this one gets the lock, after all its first checks.
 */
#[Group('mariadb')]
class AccountChangeAtTheSameTimeTest extends TestCase
{
    use CommittedData;
    use MakesGraphQLRequests;

    private const MUTATIONS = [
        'role' => 'mutation ($id: ID!) { updateUser(id: $id, input: {role: "mitglied"}) { id } }',
        'delete' => 'mutation ($id: ID!) { deleteUser(id: $id) { id } }',
        'deactivate' => 'mutation ($id: ID!) { deactivateUser(userId: $id) { id } }',
    ];

    private const UPDATE_FUNCTION = 'mutation ($id: ID!) { updateRoleFunction(id: $id, input: {rights: []}) { id } }';

    private const UPDATE_ROLE = 'mutation ($id: ID!) { updateRole(id: $id, input: {functionIds: []}) { id } }';

    private User $anna;

    private User $ben;

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() === 'sqlite') {
            $this->markTestSkipped('SQLite has no row locks. Run composer test:mariadb for this test.');
        }

        [$this->anna, $this->ben] = [User::factory()->admin()->create(), User::factory()->admin()->create()];
        config(['database.connections.second' => config('database.connections.'.DB::getDefaultConnection())]);
        $this->beforeApplicationDestroyed(fn () => DB::purge('second'));
    }

    /** @return iterable<string, array{string, string}> */
    public static function pairs(): iterable
    {
        foreach (array_keys(self::MUTATIONS) as $mine) {
            foreach (array_keys(self::MUTATIONS) as $theirs) {
                yield "{$mine} while the other one does: {$theirs}" => [$mine, $theirs];
            }
        }
    }

    #[DataProvider('pairs')]
    public function test_two_admins_never_remove_each_other(string $mine, string $theirs): void
    {
        $overtaken = $this->beforeTheLock($this->removal($this->anna, $theirs));

        $response = $this->asAnna()->graphQL(self::MUTATIONS[$mine], ['id' => $this->ben->id]);

        $this->assertTrue($overtaken(), 'the change took no lock');
        $this->assertNotNull($response->json('errors.0.message'));
        $this->assertBenIsTheAdmin();
    }

    #[DataProvider('pairs')]
    public function test_with_a_third_admin_the_one_who_lost_the_right_changes_nothing_any_more(string $mine, string $theirs): void
    {
        User::factory()->admin()->create();

        $this->test_two_admins_never_remove_each_other($mine, $theirs);
    }

    public function test_the_console_asks_the_rules_again_after_the_lock(): void
    {
        $overtaken = $this->beforeTheLock($this->removal($this->anna, 'role'));
        $refusal = app(UserDeletion::class)->delete($this->ben);

        $this->assertTrue($overtaken());
        $this->assertSame(__('roles.last_holder', ['right' => CoreRight::USERS_MANAGE->label()]), $refusal);
        $this->assertBenIsTheAdmin();
    }

    public function test_the_role_command_asks_the_rules_again_after_the_lock(): void
    {
        $overtaken = $this->beforeTheLock($this->removal($this->anna, 'deactivate'));

        $this->artisan('app:user-role', ['user' => $this->ben->email, 'role' => 'mitglied'])
            ->expectsConfirmation(__('console.user_role.confirm', ['name' => $this->ben->name, 'role' => 'mitglied']), 'yes')
            ->expectsOutputToContain(__('roles.last_holder', ['right' => CoreRight::USERS_MANAGE->label()]))
            ->assertFailed();

        $this->assertTrue($overtaken());
        $this->assertBenIsTheAdmin();
    }

    /** @return iterable<string, array{string, string}> */
    public static function rightsAndRemovals(): iterable
    {
        foreach (['function', 'role'] as $what) {
            foreach (array_keys(self::MUTATIONS) as $theirs) {
                yield "{$what} loses its rights while the other one does: {$theirs}" => [$what, $theirs];
            }
        }
    }

    /** Auftrag 173 D: Anna takes the rights of Ben's role while Ben removes Anna, after Anna's last check. */
    #[DataProvider('rightsAndRemovals')]
    public function test_nobody_is_removed_while_a_role_loses_its_rights(string $what, string $theirs): void
    {
        $ids = $this->benWithARoleOfHisOwn();
        $removal = $this->removal($this->anna, $theirs);
        $waited = null;
        Event::listen(TransactionCommitting::class, function (TransactionCommitting $event) use (&$waited, $removal): void {
            if ($waited !== null || $event->connectionName === 'second') {
                return;
            }

            try {
                DB::connection('second')->transaction(function (Connection $other) use ($removal): void {
                    $other->select('select id from roles where scope = ? for update nowait', [Role::SCOPE_SYSTEM]);
                    $removal($other);
                });
                $waited = false;
            } catch (QueryException) {
                $waited = true;
            }
        });

        $this->asAnna()->graphQL($what === 'function' ? self::UPDATE_FUNCTION : self::UPDATE_ROLE, ['id' => $ids[$what]])
            ->assertJsonMissingPath('errors');

        $this->assertTrue($waited, 'the removal did not have to wait');
        $this->assertSomebodyHoldsTheProtectedRights();
    }

    /** Auftrag 173 D: Ben removed Anna first, so Anna changes no role any more. */
    #[DataProvider('rightsAndRemovals')]
    public function test_who_was_removed_meanwhile_takes_no_rights_from_a_role(string $what, string $theirs): void
    {
        $ids = $this->benWithARoleOfHisOwn();
        $overtaken = $this->beforeTheLock($this->removal($this->anna, $theirs));

        $response = $this->asAnna()->graphQL($what === 'function' ? self::UPDATE_FUNCTION : self::UPDATE_ROLE, ['id' => $ids[$what]]);

        $this->assertTrue($overtaken(), 'the change took no lock');
        $this->assertNotNull($response->json('errors.0.message'));
        $this->assertBenIsTheAdmin();
        $this->assertSomebodyHoldsTheProtectedRights();
    }

    public function test_the_last_admin_stays_when_the_other_role_lost_its_rights_meanwhile(): void
    {
        $ids = $this->benWithARoleOfHisOwn();
        $overtaken = $this->beforeTheLock(fn (Connection $other) => $other->table('function_rights')->where('function_id', $ids['function'])->delete());
        $refusal = app(UserDeletion::class)->delete($this->anna);

        $this->assertTrue($overtaken());
        $this->assertSame(__('roles.last_holder', ['right' => CoreRight::USERS_MANAGE->label()]), $refusal);
        $this->assertSomebodyHoldsTheProtectedRights();
    }

    public function test_a_second_change_waits_until_the_first_one_is_done(): void
    {
        $second = DB::connection('second');
        $lock = fn () => $second->transaction(fn () => $second->select('select id from roles where scope = ? for update nowait', [Role::SCOPE_SYSTEM]));

        AccountChange::run(function () use ($lock): void {
            try {
                $lock();
                $this->fail('The second change did not have to wait.');
            } catch (QueryException $refused) {
                $this->assertStringContainsString('1205', $refused->getMessage());
            }
        });

        $this->assertNotEmpty($lock());
    }

    private function asAnna(): static
    {
        return $this->actingAs($this->anna)
            ->withSession([StrongAuthentication::SESSION_KEY => (string) $this->anna->id, 'auth.password_confirmed_at' => time()])
            ->withHeader('Referer', 'http://localhost');
    }

    /**
     * Ben is an admin through a role and a function nobody else has.
     *
     * @return array{role: int, function: int}
     */
    private function benWithARoleOfHisOwn(): array
    {
        $names = ['de' => 'Personen', 'en' => 'People'];
        $function = RoleFunction::create(['scope' => Role::SCOPE_SYSTEM, 'key' => 'people', 'names' => $names]);
        DB::table('function_rights')->insert(array_map(
            fn (CoreRight $right): array => ['function_id' => $function->id, 'right' => $right->value],
            UserPolicy::PROTECTED_RIGHTS,
        ));
        $role = Role::create(['scope' => Role::SCOPE_SYSTEM, 'key' => 'people', 'names' => $names]);
        $role->functions()->sync([$function->id]);
        $this->ben->forceFill(['role_id' => $role->id])->save();
        Rights::clearCache();

        return ['role' => $role->id, 'function' => $function->id];
    }

    private function assertSomebodyHoldsTheProtectedRights(): void
    {
        Rights::clearCache();

        foreach (UserPolicy::PROTECTED_RIGHTS as $right) {
            $this->assertGreaterThan(0, Rights::countUsersWith($right), $right->value);
        }
    }

    /** @return Closure(Connection): mixed */
    private function removal(User $user, string $how): Closure
    {
        $member = Role::idOf(Role::SCOPE_SYSTEM, 'mitglied');

        return function (Connection $other) use ($user, $how, $member): void {
            $row = $other->table('users')->where('id', $user->id);

            match ($how) {
                'role' => $row->update(['role_id' => $member]),
                'delete' => $row->delete(),
                'deactivate' => $row->update(['deactivated_at' => now()]),
            };
        };
    }

    /**
     * @param  Closure(Connection): mixed  $change
     * @return Closure(): bool whether it happened
     */
    private function beforeTheLock(Closure $change): Closure
    {
        $done = false;
        DB::connection()->beforeExecuting(function (string $sql) use (&$done, $change): void {
            if (! $done && str_contains($sql, 'for update')) {
                $done = true;
                $change(DB::connection('second'));
            }
        });

        return function () use (&$done): bool {
            return $done;
        };
    }

    private function assertBenIsTheAdmin(): void
    {
        $ben = $this->ben->fresh();

        $this->assertNotNull($ben);
        $this->assertFalse($ben->isDeactivated());
        $this->assertTrue(Rights::allows($ben, CoreRight::USERS_MANAGE));
    }
}
