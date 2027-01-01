<?php

namespace Tests\Feature\Mcp;

use App\Enums\Right;
use App\Enums\UserRole;
use App\Mcp\Servers\MolloPlanerServer;
use App\Models\Idea;
use App\Models\Project;
use App\Models\User;
use App\Services\IdeaProposals;
use App\Support\Rights;
use Tests\McpTools;

/**
 * create_idea and list_ideas (docs/auftrag-m6.md §2.4): the same rights as the app, Markdown through the lenient reader.
 */
class IdeaToolsTest extends McpTestCase
{
    public function test_create_idea_saves_a_private_idea_with_a_markdown_description(): void
    {
        MolloPlanerServer::actingAs($this->member)->tool(McpTools::of('create_idea'), ['title' => 'Sponsoring prüfen', 'description' => "Wir sollten **früh** fragen.\n\n- Banken\n- Vereine", 'project_id' => (string) $this->project->id])
            ->assertOk()
            ->assertSee('Sponsoring prüfen');

        $idea = Idea::query()->sole();
        $this->assertSame($this->member->id, $idea->user_id);
        $this->assertSame($this->project->id, $idea->project_id);
        $this->assertSame('bulletList', $idea->description['content'][1]['type']);
    }

    public function test_what_the_editor_cannot_hold_becomes_text_with_a_warning(): void
    {
        MolloPlanerServer::actingAs($this->member)->tool(McpTools::of('create_idea'), ['title' => 'Mit Tabelle', 'description' => "| a | b |\n|---|---|\n| 1 | 2 |"])
            ->assertOk()
            ->assertSee('warnings');

        $this->assertSame(1, Idea::query()->count());
    }

    public function test_a_project_the_person_does_not_see_is_refused_and_nothing_is_saved(): void
    {
        MolloPlanerServer::actingAs($this->stranger)->tool(McpTools::of('create_idea'), ['title' => 'Fremdes Projekt', 'project_id' => (string) $this->project->id])->assertHasErrors();

        $this->assertSame(0, Idea::query()->count());
    }

    public function test_list_ideas_shows_only_the_own_open_ones_by_default(): void
    {
        Idea::factory()->create(['user_id' => $this->member->id, 'title' => 'Meine offene']);
        Idea::factory()->create(['user_id' => $this->member->id, 'title' => 'Meine verworfene', 'status' => 'discarded']);
        Idea::factory()->create(['user_id' => $this->owner->id, 'title' => 'Fremde']);

        MolloPlanerServer::actingAs($this->member)->tool(McpTools::of('list_ideas'))->assertOk()->assertSee('Meine offene')->assertDontSee('Meine verworfene')->assertDontSee('Fremde');
        MolloPlanerServer::actingAs($this->member)->tool(McpTools::of('list_ideas'), ['status' => 'discarded'])->assertOk()->assertSee('Meine verworfene');
    }

    public function test_idea_pages_and_unicode_descriptions_are_fully_retrievable(): void
    {
        $text = str_repeat('漢', 6000);

        for ($index = 1; $index <= 51; $index++) {
            Idea::factory()->create([
                'user_id' => $this->member->id,
                'title' => $index === 51 ? 'Long description' : "Idea {$index}",
                'description' => $index === 51 ? ['type' => 'doc', 'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => $text]]]]] : null,
            ]);
        }

        $firstPage = $this->decode(MolloPlanerServer::actingAs($this->member)->tool(McpTools::of('list_ideas'), ['limit' => 50, 'max_chars' => 5000]));

        $this->assertCount(50, $firstPage['ideas']);
        $this->assertTrue($firstPage['has_more']);
        $longIdea = $firstPage['ideas'][0];
        $this->assertSame('Long description', $longIdea['title']);
        $this->assertSame(5000, mb_strlen($longIdea['description']));
        $this->assertTrue($longIdea['description_truncated']);

        $lastPage = $this->decode(MolloPlanerServer::actingAs($this->member)->tool(McpTools::of('list_ideas'), [
            'limit' => 50, 'cursor' => $firstPage['next_cursor'],
        ]));
        $this->assertCount(1, $lastPage['ideas']);
        $this->assertFalse($lastPage['has_more']);

        $rest = $this->decode(MolloPlanerServer::actingAs($this->member)->tool(McpTools::of('list_ideas'), [
            'idea_id' => $longIdea['id'], 'description_offset' => $longIdea['next_description_offset'], 'max_chars' => 2000,
        ]));
        $this->assertSame(1000, mb_strlen($rest['ideas'][0]['description']));
        $this->assertSame($text, $longIdea['description'].$rest['ideas'][0]['description']);
    }

    // ─── Proposals (Auftrag 83) ──────────────────────────────────────

    public function test_an_agent_has_ideas_create_and_proposes_a_project_to_a_person(): void
    {
        $agent = User::factory()->agent()->create(['name' => 'Ada']);
        $lead = User::factory()->role(UserRole::PROJEKTLEITUNG)->create(['email' => 'paula@example.ch']);
        $this->assertTrue(Rights::allows($agent, Right::IDEAS_CREATE));

        $created = $this->decode(MolloPlanerServer::actingAs($agent)->tool(McpTools::of('create_idea'), [
            'title' => 'Mollo-Archiv', 'for' => 'paula@example.ch', 'kind' => 'project', 'draft' => $this->draft(),
        ]));
        $this->assertSame('project', $created['idea']['kind']);
        $this->assertSame('paula@example.ch', $created['idea']['for']);

        // A person without projects.create is refused, and so is an unknown kind.
        MolloPlanerServer::actingAs($agent)->tool(McpTools::of('create_idea'), ['title' => 'Nein', 'for' => $this->member->email, 'kind' => 'project', 'draft' => $this->draft()])->assertHasErrors();
        MolloPlanerServer::actingAs($agent)->tool(McpTools::of('create_idea'), ['title' => 'Nein', 'for' => 'paula@example.ch', 'kind' => 'todo'])->assertHasErrors();
        $this->assertSame(1, Idea::query()->count());

        // The agent reads status, reason and the new project; the person sees the proposal too.
        $idea = Idea::query()->sole();
        $result = app(IdeaProposals::class)->adopt($idea, $lead, null, false);
        $this->assertTrue($result->ok());

        $mine = $this->decode(MolloPlanerServer::actingAs($agent)->tool(McpTools::of('list_ideas'), ['status' => 'adopted', 'mine' => true]));
        $this->assertSame('project', $mine['ideas'][0]['kind']);
        $this->assertSame('paula@example.ch', $mine['ideas'][0]['for']);
        $this->assertSame((string) $result->projectId, $mine['ideas'][0]['adopted_project']['id']);

        $other = Idea::factory()->create(['user_id' => $agent->id, 'addressed_to_user_id' => $lead->id, 'kind' => 'project', 'title' => 'Zweiter']);
        app(IdeaProposals::class)->discard($other, $lead, 'Später.');
        $discarded = $this->decode(MolloPlanerServer::actingAs($agent)->tool(McpTools::of('list_ideas'), ['status' => 'discarded']));
        $this->assertSame('Später.', $discarded['ideas'][0]['discard_reason']);
        $this->assertNull($discarded['ideas'][0]['adopted_project']);

        $forPaula = $this->decode(MolloPlanerServer::actingAs($lead)->tool(McpTools::of('list_ideas'), ['status' => 'discarded']));
        $this->assertSame('Zweiter', $forPaula['ideas'][0]['title']);
        $this->assertCount(0, $this->decode(MolloPlanerServer::actingAs($lead)->tool(McpTools::of('list_ideas'), ['status' => 'discarded', 'mine' => true]))['ideas']);
    }

    public function test_a_proposal_without_a_draft_is_refused_with_the_smallest_valid_one(): void
    {
        $agent = User::factory()->agent()->create();
        User::factory()->role(UserRole::PROJEKTLEITUNG)->create(['email' => 'paula@example.ch']);

        MolloPlanerServer::actingAs($agent)->tool(McpTools::of('create_idea'), ['title' => 'Ohne', 'for' => 'paula@example.ch', 'kind' => 'project'])
            ->assertHasErrors(['needs a draft', '"format":"planer-v2"', '"labels":[{"key":"feature","color":"blue"}]', 'starts with none']);
        $this->assertSame(0, Idea::query()->count());

        // The smallest draft named in the message is accepted for a project and, as an excerpt, for a plan.
        $smallest = [
            'format' => 'planer-v2', 'revision' => 0,
            'project' => ['name' => 'Name', 'locale' => 'de', 'members' => []],
            'milestones' => [['id' => 'm-new-1', 'title' => 'Start', 'todos' => [['id' => 't-new-1', 'title' => 'First', 'tasks' => [['id' => 'k-new-1', 'title' => 'Task', 'status' => 'planned']]]]]],
        ];
        $this->decode(MolloPlanerServer::actingAs($agent)->tool(McpTools::of('create_idea'), ['title' => 'Mit', 'for' => 'paula@example.ch', 'kind' => 'project', 'draft' => $smallest]));
        $this->assertSame(1, Idea::query()->count());

        $project = $this->project;
        $plan = ['format' => 'planer-v2', 'revision' => 0, 'project' => ['name' => 'Name', 'locale' => 'de', 'members' => []], 'milestones' => [['id' => 'm-new-1', 'title' => 'Mehr', 'todos' => []]]];
        $this->decode(MolloPlanerServer::actingAs($this->member)->tool(McpTools::of('create_idea'), ['title' => 'Plan', 'for' => $this->owner->email, 'kind' => 'plan', 'project_id' => (string) $project->id, 'draft' => $plan]));

        // A private idea needs no draft.
        $this->decode(MolloPlanerServer::actingAs($agent)->tool(McpTools::of('create_idea'), ['title' => 'Privat']));
        $this->assertSame(3, Idea::query()->count());
    }

    public function test_import_plan_without_a_project_tells_an_agent_to_propose_one(): void
    {
        $agent = User::factory()->agent()->create();

        MolloPlanerServer::actingAs($agent)->tool(McpTools::of('import_plan'), ['plan' => json_decode($this->draft(), true), 'mode' => 'partial'])
            ->assertHasErrors(['create_idea with kind "project"']);
        $this->assertSame(1, Project::query()->count());
    }

    private function draft(): string
    {
        return json_encode([
            'format' => 'planer-v2', 'revision' => 0, 'excerpt' => true,
            'project' => ['name' => 'Mollo-Archiv', 'locale' => 'de', 'members' => []],
            'milestones' => [['id' => 'm-new-1', 'title' => 'Start', 'todos' => []]],
        ], JSON_THROW_ON_ERROR);
    }

    /**
     * @return array<string, mixed>
     */
    private function decode(mixed $response): array
    {
        $response->assertOk();
        $content = (string) ((fn (): array => $this->content())->call($response)[0] ?? '');

        return json_decode($content, true, 512, JSON_THROW_ON_ERROR);
    }
}
