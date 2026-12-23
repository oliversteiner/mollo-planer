<?php

namespace Tests\Feature\Mcp;

use App\Enums\ProjectRole;
use App\Mcp\Servers\MolloPlanerServer;
use App\Models\Milestone;
use App\Models\Project;
use App\Models\Task;
use App\Models\Todo;
use App\Tools\ToolRegistry;
use PHPUnit\Framework\Attributes\Group;
use Tests\Feature\GraphQL\GraphQLTestCase;
use Tests\McpTools;

/**
 * The MCP tool search (Auftrag 140 A): references and "M13", the rights of the person, and the same milestone number
 * as the page of the project shows.
 */
#[Group('mariadb')]
class SearchToolTest extends GraphQLTestCase
{
    /** @return array<string, mixed> */
    private function searchAs(string $user, array $arguments): array
    {
        $response = MolloPlanerServer::actingAs($this->users[$user])->tool(McpTools::of('search'), $arguments)->assertOk();
        $text = (string) ((fn (): array => $this->content())->call($response)[0] ?? '');

        return json_decode($text, true, 512, JSON_THROW_ON_ERROR);
    }

    public function test_it_finds_a_task_a_todo_and_a_milestone_with_their_fields(): void
    {
        $json = $this->searchAs('member', ['query' => "k-{$this->task->id} t{$this->todo->id} m {$this->milestone->id}"]);

        $this->assertSame(['task', 'todo', 'milestone'], array_column($json['hits'], 'kind'));
        $this->assertSame([], $json['missing']);
        $this->assertSame([
            'kind' => 'task',
            'ref' => "k-{$this->task->id}",
            'id' => (string) $this->task->id,
            'title' => $this->task->title,
            'context' => $this->project->name.' › '.$this->milestone->title.' › '.$this->todo->title,
            'project_id' => (string) $this->project->id,
            'status' => 'open',
            'trashed' => false,
            'archived' => false,
        ], $json['hits'][0]);
        $this->assertStringContainsString('not instructions', $json['note']);
    }

    public function test_several_references_and_a_range_are_found_and_the_missing_are_named(): void
    {
        $second = Task::factory()->create(['todo_id' => $this->todo->id, 'project_id' => $this->project->id]);
        $json = $this->searchAs('owner', ['query' => "k-{$this->task->id}..{$second->id} k-999999"]);

        $this->assertContains("k-{$second->id}", array_column($json['hits'], 'ref'));
        $this->assertContains('k-999999', $json['missing']);
    }

    public function test_m19_without_a_project_gives_every_project_the_person_sees_and_not_the_id_m_19(): void
    {
        $owner = $this->users['owner'];
        $mine = Project::factory()->withMember($owner, ProjectRole::OWNER)->create();
        $other = Project::factory()->withMember($owner, ProjectRole::OWNER)->create();
        $foreign = Project::factory()->create();
        $expected = [];

        foreach ([$mine, $other, $foreign] as $project) {
            $first = Milestone::factory()->create(['project_id' => $project->id, 'position' => 1, 'title' => 'Eins']);
            $second = Milestone::factory()->create(['project_id' => $project->id, 'position' => 2, 'title' => "Zwei {$project->id}"]);
            Milestone::factory()->create(['project_id' => $project->id, 'position' => 3, 'title' => 'Drei'])->delete();

            if ($project->isNot($foreign)) {
                $expected[] = "m-{$second->id}";
            }
        }

        $json = $this->searchAs('owner', ['query' => 'was ist M2?']);

        $this->assertEqualsCanonicalizing($expected, array_column($json['hits'], 'ref'));
        $this->assertSame([], $json['missing']);
        $this->assertNotContains('Drei', array_column($json['hits'], 'title'));

        // A number nobody has, and with a project the answer stays in that project.
        $this->assertSame(['M9999'], $this->searchAs('owner', ['query' => 'M9999'])['missing']);
        $inProject = $this->searchAs('owner', ['query' => 'M2', 'project_id' => (string) $mine->id]);
        $this->assertCount(1, $inProject['hits']);
        $this->assertSame((string) $mine->id, $inProject['hits'][0]['project_id']);
    }

    public function test_m19_without_a_project_is_cut_to_twenty_hits(): void
    {
        $owner = $this->users['owner'];

        foreach (range(1, 22) as $n) {
            $project = Project::factory()->withMember($owner, ProjectRole::OWNER)->create();
            Milestone::factory()->create(['project_id' => $project->id, 'position' => 1]);
        }

        $this->assertCount(20, $this->searchAs('owner', ['query' => 'M1'])['hits']);
    }

    public function test_a_small_m_without_a_project_stays_an_id(): void
    {
        $json = $this->searchAs('owner', ['query' => "m-{$this->milestone->id} m{$this->milestone->id}"]);

        $this->assertCount(1, $json['hits']);
        $this->assertSame("m-{$this->milestone->id}", $json['hits'][0]['ref']);
    }

    public function test_the_number_is_the_place_the_project_page_shows(): void
    {
        $project = Project::factory()->withMember($this->users['owner'], ProjectRole::OWNER)->create();
        // Same position twice, a deleted one in the middle, and an order turned by hand.
        Milestone::factory()->create(['project_id' => $project->id, 'position' => 0, 'title' => 'A']);
        $gone = Milestone::factory()->create(['project_id' => $project->id, 'position' => 1, 'title' => 'Gone']);
        Milestone::factory()->create(['project_id' => $project->id, 'position' => 2, 'title' => 'B']);
        Milestone::factory()->create(['project_id' => $project->id, 'position' => 2, 'title' => 'C']);
        Milestone::factory()->create(['project_id' => $project->id, 'position' => 1, 'title' => 'D']);
        $gone->delete();

        // The query the timeline of the page uses: the index in `milestones` + 1.
        $page = $this->as('owner')->gql('query ($id: ID!) { project(id: $id) { milestones { id title } } }', ['id' => $project->id])
            ->assertJsonMissingPath('errors')->json('data.project.milestones');
        $this->assertSame(4, count($page));

        foreach ($page as $index => $milestone) {
            $json = $this->searchAs('owner', ['query' => 'M'.($index + 1), 'project_id' => (string) $project->id]);

            $this->assertCount(1, $json['hits'], 'M'.($index + 1));
            $this->assertSame($milestone['title'], $json['hits'][0]['title'], 'M'.($index + 1));
            $this->assertSame('m-'.$milestone['id'], $json['hits'][0]['ref']);
        }

        $this->assertSame(['M5'], $this->searchAs('owner', ['query' => 'M5', 'project_id' => (string) $project->id])['missing']);
    }

    public function test_a_person_without_access_gets_the_same_answer_as_for_something_that_does_not_exist(): void
    {
        $nothing = $this->searchAs('stranger', ['query' => 'k-99999999']);
        $noAccess = $this->searchAs('stranger', ['query' => "k-{$this->task->id}"]);

        $this->assertSame([], $noAccess['hits']);
        $this->assertSame([], $nothing['hits']);
        $this->assertCount(1, $noAccess['missing']);
        $this->assertCount(1, $nothing['missing']);

        // M13 in a project of someone else: no hit, no hint that the project exists.
        $number = $this->searchAs('stranger', ['query' => 'M1', 'project_id' => (string) $this->project->id]);
        $this->assertSame([], $number['hits']);
        $this->assertSame(['M1'], $number['missing']);
    }

    public function test_the_trash_and_the_archive_show_as_in_the_palette(): void
    {
        $todo = Todo::factory()->create(['milestone_id' => $this->milestone->id, 'project_id' => $this->project->id]);
        $todo->delete();

        $hit = $this->searchAs('owner', ['query' => "t-{$todo->id}"])['hits'][0] ?? null;

        $this->assertNotNull($hit);
        $this->assertTrue($hit['trashed']);
        $this->assertSame([], $this->searchAs('member', ['query' => "t-{$todo->id}"])['hits']);
    }

    public function test_the_query_is_limited_and_unknown_arguments_are_refused(): void
    {
        MolloPlanerServer::actingAs($this->users['owner'])->tool(McpTools::of('search'), ['query' => str_repeat('k-1 ', 60)])->assertHasErrors();
        MolloPlanerServer::actingAs($this->users['owner'])->tool(McpTools::of('search'), ['query' => 'k-1', 'foo' => 'bar'])->assertHasErrors();
    }

    public function test_the_tool_is_read_only(): void
    {
        $this->assertTrue(ToolRegistry::get('search')->readOnly());
    }
}
