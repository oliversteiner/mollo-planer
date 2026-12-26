<?php

namespace Tests\Feature;

use App\Core\Agents\AgentAdministration;
use App\Core\Agents\AgentAreas;
use App\Core\Rights\RightsScope;
use App\Enums\ProjectRole;
use App\Models\User;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery\MockInterface;
use Tests\Fixtures\FakeArea;
use Tests\TestCase;

/**
 * Giving and taking areas of an agent works from the contract AgentAreas alone (Auftrag 125, K2c): the area here is
 * not a project and there is none in the database.
 */
class AgentAreasTest extends TestCase
{
    use RefreshDatabase;

    public function test_areas_are_changed_through_the_contract_by_whoever_may_manage_their_members(): void
    {
        $owner = User::factory()->create();
        $guest = User::factory()->create();
        $stranger = User::factory()->create();
        $agent = User::factory()->create(['is_agent' => true]);
        $area = new FakeArea([
            $owner->id => $this->projectRole(ProjectRole::OWNER)->id,
            $guest->id => $this->projectRole(ProjectRole::GUEST)->id,
        ]);

        $this->mock(AgentAreas::class, function (MockInterface $areas) use ($area, $owner): void {
            $areas->shouldReceive('find')->andReturnUsing(fn (array $ids): array => $ids === ['1'] ? [$area] : []);
            $isArea = fn (RightsScope $given): bool => $given === $area;
            $byOwner = fn (Authenticatable $actor): bool => $actor->getAuthIdentifier() === $owner->id;
            $areas->shouldReceive('join')->once()->withArgs(fn ($actor, $given, $who): bool => $byOwner($actor) && $isArea($given));
            $areas->shouldReceive('leave')->once()->withArgs(fn ($actor, $given, $who): bool => $byOwner($actor) && $isArea($given));
        });
        $administration = app(AgentAdministration::class);

        $results = $administration->setProjects($owner, $agent, [1, 2], [1]);
        $this->assertSame([true, false, true], array_column($results, 'ok'));
        $this->assertSame([null, 'NOT_FOUND', null], array_column($results, 'code'));

        $this->assertSame('NOT_ALLOWED', $administration->setProjects($guest, $agent, [1], [])[0]['code']);
        $this->assertSame('NOT_FOUND', $administration->setProjects($stranger, $agent, [1], [])[0]['code']);
    }
}
