<?php

namespace Tests\Feature\Mcp;

use App\Models\Idea;
use App\Models\Milestone;
use App\Models\Todo;
use App\Models\User;
use App\Support\McpTokens;

/**
 * get_idea and update_idea (Auftrag 90).
 */
class UpdateIdeaToolsTest extends McpTestCase
{
    private function callTool(string $tool, array $arguments): array
    {
        $token = McpTokens::create($this->owner, 'Claude')->plainTextToken;

        return $this->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => $tool, 'arguments' => $arguments]], [
            'Accept' => 'application/json, text/event-stream',
            'Authorization' => "Bearer {$token}",
        ])->assertOk()->json('result');
    }

    private function data(array $result): array
    {
        return json_decode($result['content'][0]['text'], true, 512, JSON_THROW_ON_ERROR);
    }

    private function idea(array $attributes = []): Idea
    {
        return Idea::factory()->create(['user_id' => $this->owner->id, ...$attributes]);
    }

    public function test_get_idea_returns_the_idea_in_markdown_with_its_state(): void
    {
        $idea = $this->idea(['title' => 'Eine Idee', 'description' => ['type' => 'doc', 'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'Hallo Welt']]]]]]);

        $data = $this->data($this->callTool('get_idea', ['id' => (string) $idea->id]))['idea'];

        $this->assertSame('Eine Idee', $data['title']);
        $this->assertSame('Hallo Welt', $data['description']);
        $this->assertSame('open', $data['status']);
        $this->assertTrue($data['can_update']);
        $this->assertNotEmpty($data['updated_at']);
    }

    public function test_get_idea_does_not_give_away_a_foreign_idea(): void
    {
        $foreign = Idea::factory()->create(['title' => 'Fremd']);

        $result = $this->callTool('get_idea', ['id' => (string) $foreign->id]);

        $this->assertTrue($result['isError'] ?? false);
    }

    public function test_update_idea_replaces_and_appends(): void
    {
        $idea = $this->idea(['description' => ['type' => 'doc', 'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'Erster Absatz']]]]]]);

        $this->callTool('update_idea', ['id' => (string) $idea->id, 'title' => 'Neuer Titel', 'description' => 'Zweiter Absatz', 'mode' => 'append']);
        $this->assertSame('Neuer Titel', $idea->fresh()->title);
        $text = json_encode($idea->fresh()->description, JSON_UNESCAPED_UNICODE);
        $this->assertStringContainsString('Erster Absatz', $text);
        $this->assertStringContainsString('Zweiter Absatz', $text);

        $this->callTool('update_idea', ['id' => (string) $idea->id, 'description' => 'Nur noch das']);
        $text = json_encode($idea->fresh()->description, JSON_UNESCAPED_UNICODE);
        $this->assertStringNotContainsString('Erster Absatz', $text);
        $this->assertStringContainsString('Nur noch das', $text);
    }

    public function test_update_idea_refuses_a_stale_if_updated_at_and_says_the_current_state(): void
    {
        $idea = $this->idea(['title' => 'Vorher']);
        $seen = $idea->fresh()->updated_at->toIso8601String();
        $this->travel(5)->seconds();
        $idea->update(['title' => 'Von jemand anderem']);

        $result = $this->callTool('update_idea', ['id' => (string) $idea->id, 'title' => 'Von mir', 'if_updated_at' => $seen]);

        $this->assertTrue($result['isError'] ?? false);
        $this->assertStringContainsString($idea->fresh()->updated_at->toIso8601String(), $result['content'][0]['text']);
        $this->assertSame('Von jemand anderem', $idea->fresh()->title);
    }

    public function test_update_idea_does_not_change_an_adopted_idea_or_a_foreign_one(): void
    {
        $adopted = $this->idea(['status' => 'adopted', 'title' => 'Fertig']);
        $foreign = Idea::factory()->create(['title' => 'Fremd']);

        $this->assertTrue($this->callTool('update_idea', ['id' => (string) $adopted->id, 'title' => 'Anders'])['isError'] ?? false);
        $this->assertTrue($this->callTool('update_idea', ['id' => (string) $foreign->id, 'title' => 'Anders'])['isError'] ?? false);
        $this->assertSame('Fertig', $adopted->fresh()->title);
        $this->assertSame('Fremd', $foreign->fresh()->title);
    }

    public function test_update_idea_needs_something_to_change(): void
    {
        $this->assertTrue($this->callTool('update_idea', ['id' => (string) $this->idea()->id])['isError'] ?? false);
    }

    // ─── Archive and implementation (Auftrag 110) ────────────────────

    public function test_implemented_by_adopts_and_archives_also_an_adopted_idea_later(): void
    {
        $idea = $this->idea();

        $data = $this->data($this->callTool('update_idea', ['id' => (string) $idea->id, 'title' => 'Neu', 'implemented_by' => 'PR #12', 'implemented_at' => '2026-12-14']))['idea'];
        $this->assertSame(['Neu', 'adopted', 'PR #12', '2026-12-14'], [$data['title'], $data['status'], $data['implemented_ref'], $data['implemented_at']]);
        $this->assertNotEmpty($data['archived_at']);

        $this->assertSame('PR #13', $this->data($this->callTool('update_idea', ['id' => (string) $idea->id, 'implemented_by' => 'PR #13']))['idea']['implemented_ref']);
        $this->assertTrue($this->callTool('update_idea', ['id' => (string) $idea->id, 'title' => 'Gesperrt'])['isError'] ?? false);

        $read = $this->data($this->callTool('get_idea', ['id' => (string) $idea->id]))['idea'];
        $this->assertSame(['PR #13', '2026-12-14', []], [$read['implemented_ref'], $read['implemented_at'], $read['todos']]);
    }

    public function test_the_author_does_not_mark_a_proposal_as_implemented_before_it_is_adopted(): void
    {
        $recipient = User::factory()->create();
        $idea = $this->idea(['title' => 'Alt', 'addressed_to_user_id' => $recipient->id, 'kind' => 'project']);

        foreach ([['implemented_by' => 'PR #12', 'title' => 'Neu'], ['implemented_by' => 'PR #12', 'implemented_at' => '2026-12-14']] as $change) {
            $result = $this->callTool('update_idea', ['id' => (string) $idea->id, ...$change]);
            $this->assertTrue($result['isError'] ?? false);
            $this->assertStringContainsString(__('ideas.implemented_by_recipient'), $result['content'][0]['text']);
        }
        $this->assertSame(['Alt', 'open', null], [$idea->fresh()->title, $idea->fresh()->status->value, $idea->fresh()->implemented_ref]);

        // Discarding it first is no way around the recipient.
        $idea->forceFill(['status' => 'discarded', 'discarded_at' => now()])->save();
        $result = $this->callTool('update_idea', ['id' => (string) $idea->id, 'implemented_by' => 'PR #12']);
        $this->assertStringContainsString(__('ideas.implemented_by_recipient'), $result['content'][0]['text']);
        $this->assertSame(['discarded', null], [$idea->fresh()->status->value, $idea->fresh()->implemented_ref]);

        $idea->forceFill(['status' => 'adopted', 'adopted_at' => now()])->save();
        $this->assertSame('PR #12', $this->data($this->callTool('update_idea', ['id' => (string) $idea->id, 'implemented_by' => 'PR #12']))['idea']['implemented_ref']);
    }

    public function test_one_call_is_all_or_nothing(): void
    {
        $idea = $this->idea(['title' => 'Alt']);

        $this->assertTrue($this->callTool('update_idea', ['id' => (string) $idea->id, 'title' => 'Neu', 'implemented_at' => '2026-12-14'])['isError'] ?? false, 'A date alone does not say with what.');
        $this->assertSame('Alt', $idea->fresh()->title);
    }

    public function test_if_updated_at_also_guards_the_archive(): void
    {
        $idea = $this->idea();

        $this->assertTrue($this->callTool('update_idea', ['id' => (string) $idea->id, 'archived' => true, 'if_updated_at' => '2020-01-01T00:00:00Z'])['isError'] ?? false);
        $this->assertNull($idea->fresh()->archived_at);
    }

    public function test_if_updated_at_says_nothing_about_an_idea_the_person_does_not_see(): void
    {
        $foreign = Idea::factory()->create(['updated_at' => '2026-12-14 09:30:00']);
        $ask = fn (array $more): array => $this->callTool('update_idea', ['id' => (string) $foreign->id, 'archived' => true, ...$more]);

        $this->assertTrue($ask(['if_updated_at' => '2020-01-01T00:00:00Z'])['isError'] ?? false);
        $this->assertSame($ask([])['content'], $ask(['if_updated_at' => '2020-01-01T00:00:00Z'])['content'], 'The same refusal as without it.');
        $this->assertNull($foreign->fresh()->archived_at);
    }

    public function test_archived_moves_to_the_archive_and_back_only_for_those_who_may(): void
    {
        $idea = $this->idea();
        $foreign = Idea::factory()->create();

        $this->callTool('update_idea', ['id' => (string) $idea->id, 'archived' => true]);
        $this->assertNotNull($idea->fresh()->archived_at);
        $this->assertSame('open', $idea->fresh()->status->value);
        $this->callTool('update_idea', ['id' => (string) $idea->id, 'archived' => false]);
        $this->assertNull($idea->fresh()->archived_at);

        foreach ([['archived' => true], ['implemented_by' => 'x']] as $change) {
            $this->assertTrue($this->callTool('update_idea', ['id' => (string) $foreign->id, ...$change])['isError'] ?? false);
        }
        $this->assertNull($foreign->fresh()->archived_at);
    }

    public function test_list_ideas_shows_the_archive_only_when_asked(): void
    {
        $this->idea(['title' => 'Offen']);
        $this->idea(['title' => 'Weg', 'archived_at' => now()]);
        $done = $this->idea(['title' => 'Fertig', 'status' => 'adopted', 'archived_at' => now(), 'implemented_ref' => 'Auftrag 90', 'implemented_at' => '2026-12-14']);
        $todo = Todo::factory()->for(Milestone::factory()->for($this->project))->create(['idea_id' => $done->id]);
        Todo::factory()->create(['idea_id' => $done->id]); // of a project the person does not see: not listed
        $titles = fn (array $arguments): array => array_column($this->data($this->callTool('list_ideas', $arguments))['ideas'], 'title');

        $this->assertSame(['Offen'], $titles([]));
        $this->assertSame(['Offen'], $titles(['archived' => false]));
        $this->assertEqualsCanonicalizing(['Weg', 'Fertig'], $titles(['archived' => true]));
        $this->assertSame(['Weg'], $titles(['archived' => true, 'status' => 'open']));
        $this->assertSame(['Fertig'], $titles(['status' => 'adopted']), 'Adopted ideas are archived: asking for them finds them.');
        $this->assertSame(['Fertig'], $titles(['idea_id' => (string) $done->id]));

        $item = $this->data($this->callTool('list_ideas', ['status' => 'adopted']))['ideas'][0];
        $this->assertSame(['Auftrag 90', '2026-12-14', ['t-'.$todo->id]], [$item['implemented_ref'], $item['implemented_at'], $item['todos']]);
        $this->assertArrayNotHasKey('archived_at', $this->data($this->callTool('list_ideas', []))['ideas'][0], 'Only what is set.');
    }
}
