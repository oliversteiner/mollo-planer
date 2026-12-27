<?php

namespace Tests\Feature\GraphQL;

use App\Core\Rights\AreaDirectory;
use App\Core\Rights\RightsScope;
use App\Enums\ProjectRole;
use Mockery\MockInterface;
use Tests\Fixtures\FakeArea;

/**
 * The people for an area come from the contract AreaDirectory alone (Auftrag 126, K3a): the area here is not a project.
 */
class MemberCandidatesAreaTest extends GraphQLTestCase
{
    public function test_people_are_offered_for_an_area_that_is_not_a_project(): void
    {
        // Neither is a member of the project of the test case.
        $owner = $this->users['stranger'];
        $guest = $this->users['lesend'];
        $area = new FakeArea([
            $owner->id => $this->projectRole(ProjectRole::OWNER)->id,
            $guest->id => $this->projectRole(ProjectRole::GUEST)->id,
        ]);
        $this->mock(AreaDirectory::class, function (MockInterface $areas) use ($area, $owner, $guest): void {
            $areas->shouldReceive('find')->andReturnUsing(fn (int|string $id): ?RightsScope => (string) $id === '77' ? $area : null);
            // Asked once: only for the owner, never before the right is checked.
            $areas->shouldReceive('memberIds')->once()->with($area)->andReturn([$owner->id, $guest->id]);
        });

        $isMember = collect($this->candidates('stranger', 77))->pluck('isMember', 'name');
        $this->assertTrue($isMember['Eva Stranger']);
        $this->assertTrue($isMember['Lea Lesend']);
        $this->assertFalse($isMember['Ben Owner']);

        $this->assertSame([], $this->candidates('lesend', 77));
        $this->assertSame([], $this->candidates('stranger', 78), 'no such area');
    }

    /** @return list<array{name: string, isMember: bool}> */
    private function candidates(string $viewer, int $areaId): array
    {
        return $this->as($viewer)
            ->gql('query ($id: ID) { memberCandidates(projectId: $id) { name isMember } }', ['id' => $areaId])
            ->assertGraphQLErrorFree()
            ->json('data.memberCandidates');
    }
}
