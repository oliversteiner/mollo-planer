<?php

namespace Tests\Feature\Mcp;

use App\Models\Idea;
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
}
