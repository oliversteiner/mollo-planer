<?php

namespace Tests\Unit;

use App\Core\Addressbook\AddressbookRight;
use App\Core\Rights\CoreRight;
use App\Core\Rights\CoreRightsDefaults;
use App\Core\Rights\RegisteredRight;
use App\Core\Rights\RightsCatalog;
use App\Enums\Right;
use App\Support\Rights;
use InvalidArgumentException;
use Tests\Fixtures\ClubRight;
use Tests\TestCase;

/**
 * The rights of an app are registered with the base (Auftrag 125, K2b). The base works with any app, so most tests use
 * the rights of an app that is not the planner.
 */
class RightsCatalogTest extends TestCase
{
    /**
     * @param  list<RegisteredRight>|null  $rights
     * @param  array<string, RegisteredRight>  $coreBefore
     */
    private function club(?array $rights = null, array $coreBefore = [], RegisteredRight $deleteArea = ClubRight::CLUB_DELETE): RightsCatalog
    {
        return new RightsCatalog($rights ?? ClubRight::cases(), ClubRight::CLUBS_VIEW_ALL, ClubRight::CLUBS_MANAGE_ANY, $deleteArea, ClubRight::CLUBS_CREATE, $coreBefore);
    }

    public function test_an_app_gets_the_rights_of_the_base_after_its_own(): void
    {
        $this->assertSame([...ClubRight::cases(), ...CoreRight::cases()], $this->club()->all());
    }

    public function test_rights_of_the_base_can_be_listed_before_a_right_of_the_app(): void
    {
        $system = $this->club(coreBefore: [CoreRight::USERS_MANAGE->value => ClubRight::CLUBS_MANAGE_ANY])->ofScope(RegisteredRight::SCOPE_SYSTEM);

        $this->assertSame([ClubRight::CLUBS_VIEW_ALL, CoreRight::USERS_MANAGE, ClubRight::CLUBS_MANAGE_ANY], array_slice($system, 0, 3));
        $this->assertCount(3 + 6, $system);
    }

    public function test_a_right_is_found_by_its_value(): void
    {
        $this->assertSame(ClubRight::CLUB_DELETE, $this->club()->find('club.delete'));
        $this->assertSame(CoreRight::USERS_MANAGE, $this->club()->find('users.manage'));
        $this->assertNull($this->club()->find('project.delete'));
    }

    public function test_a_right_cannot_be_registered_twice(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('club.delete is registered twice');

        $this->club([...ClubRight::cases(), ClubRight::CLUB_DELETE]);
    }

    public function test_a_right_the_base_asks_for_must_be_registered(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('project.delete is not registered');

        $this->club(deleteArea: Right::PROJECT_DELETE);
    }

    public function test_a_right_the_base_asks_for_must_have_the_expected_scope(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('clubs.viewAll is not registered or has the wrong scope');

        $this->club(deleteArea: ClubRight::CLUBS_VIEW_ALL);
    }

    public function test_a_right_includes_others_also_through_another_one(): void
    {
        $this->assertSame(['billing.manage', 'addressbook.manage', 'addressbook.view'], Rights::catalog()->withIncluded(['billing.manage']));
        $this->assertSame(['addressbook.view'], Rights::catalog()->withIncluded(['addressbook.view']));
        $this->assertSame(['clubs.viewAll', 'unknown'], $this->club()->withIncluded(['clubs.viewAll', 'unknown', 'clubs.viewAll']));
    }

    public function test_a_right_cannot_include_one_that_is_not_registered_or_of_another_scope(): void
    {
        foreach ([Right::PROJECT_DELETE, ClubRight::CLUB_DELETE] as $included) {
            try {
                new RightsCatalog(ClubRight::cases(), ClubRight::CLUBS_VIEW_ALL, ClubRight::CLUBS_MANAGE_ANY, ClubRight::CLUB_DELETE, ClubRight::CLUBS_CREATE, includes: [ClubRight::CLUBS_CREATE->value => [$included]]);
                $this->fail('Accepted '.$included->value);
            } catch (InvalidArgumentException $exception) {
                $this->assertStringContainsString("cannot include {$included->value}", $exception->getMessage());
            }
        }
    }

    public function test_rights_never_for_agents_come_from_both_sources(): void
    {
        $never = array_values(array_filter(Rights::catalog()->all(), fn (RegisteredRight $right): bool => $right->isNeverForAgents()));

        $this->assertSame([Right::BILLING_MANAGE, ...AddressbookRight::cases(), CoreRight::AGENTS_MANAGE], $never);
    }

    public function test_standard_functions_of_the_base_grant_every_system_right_of_the_base_and_no_other(): void
    {
        $granted = array_merge(...array_column(CoreRightsDefaults::SYSTEM_FUNCTIONS, 'rights'));
        $system = array_filter(CoreRight::cases(), fn (CoreRight $right): bool => $right->isSystem());

        $this->assertEqualsCanonicalizing(array_column($system, 'value'), $granted);
    }
}
