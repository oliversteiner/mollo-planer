<?php

namespace Tests\Feature;

use App\Core\Rights\InRightsScope;
use App\Core\Rights\RegisteredRight;
use App\Core\Rights\RightsScope;
use App\Enums\ProjectRole;
use App\Enums\Right;
use App\Enums\UserRole;
use App\Models\Project;
use App\Models\User;
use App\Policies\Concerns\ChecksProjectAbilities;
use App\Support\Rights;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Fixtures\FakeArea;
use Tests\TestCase;

/**
 * Rights in an area that is not a project (Auftrag 125, K2a): Rights and the check of the policies work from the
 * contract RightsScope alone. There is no project in the database in any of these tests.
 */
class RightsScopeTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $guest;

    private User $stranger;

    protected function setUp(): void
    {
        parent::setUp();

        $this->owner = User::factory()->create();
        $this->guest = User::factory()->create();
        $this->stranger = User::factory()->create();
    }

    private function area(bool $archived = false, string $kind = RegisteredRight::SCOPE_PROJECT): FakeArea
    {
        return new FakeArea([
            $this->owner->id => $this->projectRole(ProjectRole::OWNER)->id,
            $this->guest->id => $this->projectRole(ProjectRole::GUEST)->id,
        ], $archived, $kind);
    }

    public function test_the_role_in_the_area_decides(): void
    {
        $area = $this->area();

        $this->assertTrue(Rights::allows($this->owner, Right::PROJECT_DELETE, $area));
        $this->assertFalse(Rights::allows($this->guest, Right::PROJECT_UPDATE, $area));
        $this->assertFalse(Rights::allows($this->stranger, Right::PROJECT_UPDATE, $area));
        $this->assertFalse(Rights::allows(null, Right::PROJECT_UPDATE, $area));

        $this->assertSame(Rights::rightsOfRole($this->projectRole(ProjectRole::OWNER)), Rights::rightsOf($this->owner, $area));
        $this->assertSame([], Rights::rightsOf($this->stranger, $area));
        $this->assertSame(0, Project::query()->count());
    }

    public function test_members_see_the_area_and_owners_change_its_members(): void
    {
        $area = $this->area();
        $guest = $this->projectRole(ProjectRole::GUEST);

        $this->assertTrue(Rights::canView($this->guest, $area));
        $this->assertFalse(Rights::canView($this->stranger, $area));
        $this->assertTrue(Rights::canChangeMembership($this->owner, $area, null, $guest));
        $this->assertFalse(Rights::canChangeMembership($this->guest, $area, null, $guest));
    }

    public function test_an_archived_area_keeps_only_the_rights_that_hold_when_archived(): void
    {
        $area = $this->area(archived: true);

        $this->assertFalse(Rights::allows($this->owner, Right::PROJECT_UPDATE, $area));
        $this->assertTrue(Rights::allows($this->owner, Right::PROJECT_ARCHIVE, $area));
        $this->assertTrue(Rights::refusedByArchive($this->owner, Right::PROJECT_UPDATE, $area));
        $this->assertFalse(Rights::refusedByArchive($this->stranger, Right::PROJECT_UPDATE, $area));
    }

    public function test_an_admin_has_every_right_of_the_kind_without_a_role(): void
    {
        $admin = User::factory()->create(['role_id' => $this->systemRole(UserRole::ADMIN)->id]);

        $this->assertTrue(Rights::allows($admin, Right::PROJECT_DELETE, $this->area()));
        $this->assertSame(Rights::ofScope(RegisteredRight::SCOPE_PROJECT), Rights::rightsOf($admin, $this->area()));
    }

    public function test_rights_of_another_kind_grant_nothing(): void
    {
        $club = $this->area(kind: 'club');
        $admin = User::factory()->create(['role_id' => $this->systemRole(UserRole::ADMIN)->id]);

        foreach ([$this->owner, $admin] as $user) {
            $this->assertFalse(Rights::allows($user, Right::PROJECT_UPDATE, $club));
            $this->assertSame([], Rights::rightsOf($user, $club));
        }

        $archived = $this->area(archived: true, kind: 'club');
        $this->assertFalse(Rights::refusedByArchive($this->owner, Right::PROJECT_UPDATE, $archived), 'The kind refuses it, not the archive.');
    }

    public function test_policies_ask_the_area_and_what_lives_in_it(): void
    {
        $policy = new class
        {
            use ChecksProjectAbilities;

            public function update(User $user, RightsScope|InRightsScope $model): bool
            {
                return $this->allows($user, $model, Right::PROJECT_UPDATE);
            }
        };
        $in = fn (RightsScope $area): InRightsScope => new class($area) implements InRightsScope
        {
            public function __construct(private readonly RightsScope $area) {}

            public function rightsScope(): RightsScope
            {
                return $this->area;
            }
        };

        $this->assertTrue($policy->update($this->owner, $this->area()));
        $this->assertTrue($policy->update($this->owner, $in($this->area())));
        $this->assertFalse($policy->update($this->guest, $in($this->area())));

        $this->expectException(AuthorizationException::class);
        $this->expectExceptionMessage(__('projects.archived'));
        $policy->update($this->owner, $in($this->area(archived: true)));
    }
}
