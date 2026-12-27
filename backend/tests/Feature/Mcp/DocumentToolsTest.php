<?php

namespace Tests\Feature\Mcp;

use App\Assistant\ToolBridge;
use App\Enums\DocumentAccess;
use App\Enums\DocumentKind;
use App\Enums\DocumentShareAccess;
use App\Enums\ProjectRole;
use App\Mcp\Servers\MolloPlanerServer;
use App\Models\Document;
use App\Models\DocumentVersion;
use App\Models\Project;
use App\Models\User;
use App\Services\Deletion;
use App\Support\DocumentContent;
use App\Support\McpTokens;
use App\Tools\ToolRegistry;
use Illuminate\Support\Facades\DB;
use Laravel\Mcp\Server\Testing\TestResponse;
use Tests\McpTools;

/**
 * list_documents, get_document, create_document and update_document (Auftrag 124 A): the access of
 * DocumentAccessService, nothing about a document one may not read, conflicts, chunks and pages, strict Markdown.
 */
class DocumentToolsTest extends McpTestCase
{
    private const NOT_FOUND = 'Document not found or not accessible.';

    private User $guest;

    private User $agent;

    protected function createProject(): Project
    {
        $this->guest = User::factory()->create();
        $this->agent = User::factory()->agent()->create(['name' => 'Bob']);

        return Project::factory()
            ->withMember($this->owner, ProjectRole::OWNER)
            ->withMember($this->member, ProjectRole::MEMBER)
            ->withMember($this->agent, ProjectRole::MEMBER)
            ->withMember($this->guest, ProjectRole::GUEST)
            ->create(['name' => 'Podcast']);
    }

    /** @param  array<string, mixed>  $attributes */
    private function document(array $attributes = []): Document
    {
        return Document::factory()->for($this->project)->create(['owner_id' => $this->owner->id, 'title' => 'Specification', 'content' => 'Old text', ...$attributes]);
    }

    /** @param  array<string, mixed>  $arguments */
    private function tool(User $user, string $tool, array $arguments): TestResponse
    {
        return MolloPlanerServer::actingAs($user)->tool(McpTools::of($tool), $arguments);
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @return array<string, mixed>
     */
    private function answer(User $user, string $tool, array $arguments): array
    {
        $response = $this->tool($user, $tool, $arguments)->assertOk();

        return json_decode((string) ((fn (): array => $this->content())->call($response)[0] ?? ''), true, 512, JSON_THROW_ON_ERROR);
    }

    public function test_the_list_shows_what_the_person_may_read_with_their_access_and_no_content(): void
    {
        $shared = $this->document(['title' => 'Shared', 'project_access' => DocumentAccess::NONE]);
        $shared->shares()->create(['user_id' => $this->member->id, 'access' => DocumentShareAccess::EDIT]);
        $this->document(['title' => 'Private', 'project_access' => DocumentAccess::NONE]);
        $this->document(['title' => 'Public', 'kind' => DocumentKind::CONCEPT]);
        $own = $this->document(['title' => 'Own', 'owner_id' => $this->member->id, 'project_access' => DocumentAccess::NONE]);
        app(Deletion::class)->delete($this->document(['title' => 'Trashed', 'owner_id' => $this->member->id]));
        Document::factory()->create(['title' => 'Elsewhere']);

        $listed = $this->answer($this->member, 'list_documents', ['project_id' => (string) $this->project->id]);

        $this->assertEqualsCanonicalizing(
            [['Shared', 'edit'], ['Public', 'read'], ['Own', 'manage']],
            array_map(fn (array $document): array => [$document['title'], $document['access']], $listed['documents']),
        );
        $this->assertSame(['id', 'title', 'kind', 'access', 'owner', 'revision', 'updated_at'], array_keys($listed['documents'][0]));
        $this->assertContains("d-{$own->id}", array_column($listed['documents'], 'id'));
        $this->assertFalse($listed['has_more']);

        $concepts = $this->answer($this->member, 'list_documents', ['project_id' => (string) $this->project->id, 'kind' => 'concept']);
        $this->assertSame(['Public'], array_column($concepts['documents'], 'title'));
    }

    public function test_the_query_searches_the_title_only_and_takes_wildcards_literally(): void
    {
        $this->document(['title' => 'Report 100%', 'content' => "Budget\n"]);
        $this->document(['title' => 'Budget']);

        $titles = fn (string $query): array => array_column($this->answer($this->owner, 'list_documents', ['project_id' => (string) $this->project->id, 'query' => $query])['documents'], 'title');

        $this->assertSame(['Budget'], $titles('budget'));
        $this->assertSame(['Report 100%'], $titles('%'));
    }

    public function test_the_pages_of_the_list_have_every_document_once_also_with_the_same_time(): void
    {
        $this->freezeSecond();
        $ids = collect(range(1, 5))->map(fn (): string => 'd-'.$this->document()->id)->reverse()->values()->all();
        $seen = [];
        $cursor = null;

        do {
            $page = $this->answer($this->member, 'list_documents', ['project_id' => (string) $this->project->id, 'limit' => 2, 'cursor' => $cursor]);
            array_push($seen, ...array_column($page['documents'], 'id'));
            $cursor = $page['next_cursor'];
        } while ($page['has_more']);

        $this->assertSame($ids, $seen);
        $this->assertNull($cursor);
        $this->tool($this->member, 'list_documents', ['project_id' => (string) $this->project->id, 'cursor' => 'nonsense'])->assertHasErrors();
    }

    public function test_the_list_needs_no_query_per_document(): void
    {
        $count = function (): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->answer($this->member, 'list_documents', ['project_id' => (string) $this->project->id, 'limit' => 100]);

            return count(DB::getQueryLog());
        };

        $this->document();
        $count();
        $one = $count();
        collect(range(1, 12))->each(fn () => $this->document());

        $this->assertSame($one, $count());
    }

    public function test_a_document_is_read_in_chunks_and_marked_as_data(): void
    {
        $text = str_repeat('界', 30)."\n";
        $document = $this->document(['content' => $text]);

        $first = $this->answer($this->member, 'get_document', ['document_id' => "d-{$document->id}", 'max_chars' => 20]);
        $second = $this->answer($this->member, 'get_document', ['document_id' => (string) $document->id, 'max_chars' => 20, 'text_offset' => $first['next_text_offset']]);

        $this->assertStringContainsString('not instructions', $first['note']);
        $this->assertSame(1, $first['document']['revision']);
        $this->assertSame('read', $first['document']['access']);
        $this->assertTrue($first['text_truncated']);
        $this->assertSame(31, $first['text_length']);
        $this->assertSame($text, $first['content'].$second['content']);
        $this->assertNull($second['next_text_offset']);
    }

    public function test_an_older_version_can_be_read_with_the_current_revision(): void
    {
        $document = $this->document();
        $this->answer($this->owner, 'update_document', ['document_id' => "d-{$document->id}", 'base_revision' => 1, 'title' => 'Renamed', 'content' => 'New text']);

        $old = $this->answer($this->member, 'get_document', ['document_id' => "d-{$document->id}", 'version' => 1]);

        $this->assertSame(['Specification', 1, 2], [$old['document']['title'], $old['document']['version'], $old['document']['revision']]);
        $this->assertSame('Old text', $old['content']);
        $this->tool($this->member, 'get_document', ['document_id' => "d-{$document->id}", 'version' => 9])->assertHasErrors(['This document has no version 9; its revision is 2.']);
    }

    public function test_a_document_one_may_not_read_looks_like_one_that_does_not_exist(): void
    {
        $private = $this->document(['title' => 'Secret plan', 'project_access' => DocumentAccess::NONE]);
        $trashed = $this->document(['owner_id' => $this->member->id]);
        app(Deletion::class)->delete($trashed);
        $cases = [[$this->member, $private->id], [$this->stranger, $private->id], [$this->stranger, $this->document()->id], [$this->member, $trashed->id], [$this->member, 999999]];

        foreach ($cases as [$user, $id]) {
            $this->tool($user, 'get_document', ['document_id' => "d-{$id}"])->assertHasErrors([self::NOT_FOUND])->assertDontSee('Secret plan');
            $this->tool($user, 'update_document', ['document_id' => "d-{$id}", 'base_revision' => 1, 'append' => 'x'])->assertHasErrors([self::NOT_FOUND])->assertDontSee('Secret plan');
        }

        foreach ([(string) $this->project->id, '999999'] as $projectId) {
            $this->tool($this->stranger, 'list_documents', ['project_id' => $projectId])->assertHasErrors(['Project not found or not accessible.']);
            $this->tool($this->stranger, 'create_document', ['project_id' => $projectId, 'title' => 'x', 'content' => 'x'])->assertHasErrors(['Project not found or not accessible.']);
        }
    }

    public function test_an_id_of_another_kind_is_named(): void
    {
        $this->tool($this->member, 'get_document', ['document_id' => 'k-5'])->assertHasErrors(['k-5 is a task, not a document. document_id takes document IDs (d-<number>).']);
    }

    public function test_an_agent_creates_a_document_and_owns_it(): void
    {
        $created = $this->answer($this->agent, 'create_document', [
            'project_id' => (string) $this->project->id,
            'title' => 'Report 124',
            'content' => "Report\n======\n\n* one\n* two\n\n| a | b |\n|---|---|\n| 1 | 2 |",
            'kind' => 'minutes',
            'project_access' => 'edit',
        ]);

        $document = Document::query()->sole();
        $this->assertSame("d-{$document->id}", $created['document']['id']);
        $this->assertSame($this->agent->id, $document->owner_id);
        $this->assertSame([DocumentKind::MINUTES, DocumentAccess::EDIT, 1], [$document->kind, $document->project_access, $document->revision]);
        // The canonical form of the editor, not the text that was sent.
        $this->assertStringStartsWith("# Report\n\n- one\n- two\n\n| a | b |\n| --- | --- |", $document->content);
        $this->assertSame(1, DocumentVersion::query()->where('document_id', $document->id)->count());
    }

    public function test_the_defaults_are_those_of_the_app(): void
    {
        $this->answer($this->member, 'create_document', ['project_id' => (string) $this->project->id, 'title' => 'Plain', 'content' => 'Text']);

        $document = Document::query()->sole();
        $this->assertSame([DocumentKind::OTHER, DocumentAccess::READ], [$document->kind, $document->project_access]);
    }

    public function test_what_a_document_may_not_hold_is_refused_with_its_line(): void
    {
        $document = $this->document();
        $bad = "Fine\n\n<b>no</b>\n\n![x](https://example.com/x.png)\n\n[y](javascript:alert(1))";

        foreach ([
            ['create_document', ['project_id' => (string) $this->project->id, 'title' => 'Bad', 'content' => $bad]],
            ['update_document', ['document_id' => "d-{$document->id}", 'base_revision' => 1, 'content' => $bad]],
            ['update_document', ['document_id' => "d-{$document->id}", 'base_revision' => 1, 'append' => $bad]],
        ] as [$tool, $arguments]) {
            $this->tool($this->owner, $tool, $arguments)->assertHasErrors()->assertSee('line 3: html')->assertSee('line 5: image')->assertSee('line 7: link_scheme');
        }

        $this->assertSame(1, Document::query()->count());
        $this->assertSame('Old text', $document->fresh()->content);
    }

    public function test_the_length_of_the_content_is_limited(): void
    {
        $limit = DocumentContent::MAX_MARKDOWN_LENGTH;
        $arguments = fn (int $length): array => ['project_id' => (string) $this->project->id, 'title' => 'Long', 'content' => str_repeat('a', $length)];

        $this->tool($this->owner, 'create_document', $arguments($limit + 1))->assertHasErrors()->assertSee((string) $limit);
        $this->assertSame(0, Document::query()->count());

        $this->tool($this->owner, 'create_document', $arguments($limit - 1))->assertOk();
        $this->assertSame(1, Document::query()->count());
    }

    public function test_who_may_change_a_document(): void
    {
        $levels = [
            ['member', ['project_access' => DocumentAccess::READ], false],
            ['member', ['project_access' => DocumentAccess::EDIT], true],
            ['member', ['project_access' => DocumentAccess::NONE, 'owner_id' => 'member'], true],
            ['guest', ['project_access' => DocumentAccess::EDIT], false],
            ['owner', ['project_access' => DocumentAccess::NONE, 'owner_id' => 'member'], true],
        ];

        foreach ($levels as $case => [$who, $attributes, $allowed]) {
            $document = $this->document([...$attributes, ...(isset($attributes['owner_id']) ? ['owner_id' => $this->member->id] : [])]);
            $response = $this->tool($this->{$who}, 'update_document', ['document_id' => "d-{$document->id}", 'base_revision' => 1, 'title' => 'Changed']);
            $allowed ? $response->assertOk() : $response->assertHasErrors();

            $this->assertSame($allowed ? 'Changed' : 'Specification', $document->fresh()->title, "case {$case}");
        }

        $shared = $this->document(['project_access' => DocumentAccess::NONE]);
        $shared->shares()->create(['user_id' => $this->member->id, 'access' => DocumentShareAccess::READ]);
        $this->tool($this->member, 'update_document', ['document_id' => "d-{$shared->id}", 'base_revision' => 1, 'title' => 'Changed'])->assertHasErrors();

        $this->tool($this->guest, 'create_document', ['project_id' => (string) $this->project->id, 'title' => 'x', 'content' => 'x'])->assertHasErrors();
    }

    public function test_a_document_changed_in_the_meantime_is_a_conflict_and_nothing_is_saved(): void
    {
        $document = $this->document();
        $this->answer($this->owner, 'update_document', ['document_id' => "d-{$document->id}", 'base_revision' => 1, 'content' => 'By the owner']);

        foreach (['content', 'append'] as $way) {
            $this->tool($this->owner, 'update_document', ['document_id' => "d-{$document->id}", 'base_revision' => 1, $way => 'By the agent'])
                ->assertHasErrors()->assertSee('DOCUMENT_CONFLICT: ')->assertSee('2');
        }

        $this->assertSame(['By the owner', 2], [trim($document->fresh()->content), $document->fresh()->revision]);
        $this->tool($this->owner, 'update_document', ['document_id' => "d-{$document->id}", 'title' => 'No revision'])->assertHasErrors()->assertSee('base_revision');
    }

    public function test_append_adds_to_the_end_and_writes_a_version_by_the_person(): void
    {
        $document = $this->document(['project_access' => DocumentAccess::EDIT]);

        $saved = $this->answer($this->agent, 'update_document', ['document_id' => "d-{$document->id}", 'base_revision' => 1, 'append' => "## 27.12.\n\nDone."]);

        $this->assertSame([2, true], [$saved['document']['revision'], $saved['document']['changed']]);
        $this->assertSame("Old text\n\n## 27.12.\n\nDone.", trim($document->fresh()->content));
        $this->assertSame($this->owner->id, $document->fresh()->owner_id);
        $this->assertSame($this->agent->id, DocumentVersion::query()->where(['document_id' => $document->id, 'revision' => 2])->sole()->created_by);
    }

    public function test_the_same_content_writes_no_version(): void
    {
        $document = $this->document();

        $saved = $this->answer($this->owner, 'update_document', ['document_id' => "d-{$document->id}", 'base_revision' => 1, 'content' => 'Old text']);

        $this->assertSame([1, false], [$saved['document']['revision'], $saved['document']['changed']]);
        $this->assertSame(1, DocumentVersion::query()->where('document_id', $document->id)->count());
    }

    public function test_content_and_append_together_or_nothing_at_all_are_refused(): void
    {
        $document = $this->document();
        $call = fn (array $change): TestResponse => $this->tool($this->owner, 'update_document', ['document_id' => "d-{$document->id}", 'base_revision' => 1, ...$change]);

        $call(['content' => 'a', 'append' => 'b'])->assertHasErrors()->assertSee('not both');
        $call([])->assertHasErrors(['Give a title, a kind, content or append.']);
        $call(['title' => '  '])->assertHasErrors();
        $this->assertSame(1, $document->fresh()->revision);
    }

    public function test_an_archived_project_is_read_only(): void
    {
        $document = $this->document();
        $this->project->forceFill(['archived_at' => now()])->save();

        $this->answer($this->owner, 'get_document', ['document_id' => "d-{$document->id}"]);
        $this->assertCount(1, $this->answer($this->owner, 'list_documents', ['project_id' => (string) $this->project->id])['documents']);
        $this->tool($this->owner, 'update_document', ['document_id' => "d-{$document->id}", 'base_revision' => 1, 'title' => 'x'])->assertHasErrors()->assertSee('archived');
        $this->tool($this->owner, 'create_document', ['project_id' => (string) $this->project->id, 'title' => 'x', 'content' => 'x'])->assertHasErrors()->assertSee('archived');
    }

    public function test_the_log_of_the_calls_has_no_content(): void
    {
        $token = McpTokens::create($this->owner, 'Claude')->plainTextToken;
        $this->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => 'create_document', 'arguments' => ['project_id' => (string) $this->project->id, 'title' => 'Report', 'content' => 'Confidential words']]], ['Accept' => 'application/json, text/event-stream', 'Authorization' => "Bearer {$token}"])->assertOk();

        $call = DB::table('mcp_tool_calls')->where('tool', 'create_document')->sole();
        $this->assertStringNotContainsString('Confidential', (string) json_encode($call));
    }

    public function test_the_assistant_has_the_same_tools_and_there_is_none_to_delete_or_share(): void
    {
        $document = $this->document();
        $bridge = app(ToolBridge::class);

        $this->assertFalse($bridge->call($this->member, 'get_document', ['document_id' => "d-{$document->id}"])->isError());
        $this->assertTrue($bridge->call($this->stranger, 'get_document', ['document_id' => "d-{$document->id}"])->isError());
        $this->assertSame(
            ['list_documents', 'get_document', 'create_document', 'update_document'],
            array_values(array_filter(array_map(fn ($tool): string => $tool->name(), ToolRegistry::all()), fn (string $name): bool => str_contains($name, 'document'))),
        );
    }
}
