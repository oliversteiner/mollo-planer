<?php

namespace Tests\Feature\Mcp;

use App\Assistant\ToolBridge;
use App\Core\Activity\ActivityChannel;
use App\Core\Activity\ActivityContext;
use App\Core\Activity\ActivityEntry;
use App\Core\Activity\ActivityServiceProvider;
use App\Core\Activity\ActorKind;
use App\Enums\ProjectRole;
use App\Models\Task;
use App\Models\User;
use App\Support\McpTokens;
use Illuminate\Console\Events\CommandStarting;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Process;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\NullOutput;
use Tests\Feature\GraphQL\GraphQLTestCase;

/** The same change of a task through every entrance carries the right channel, account and access (Auftrag 53 A). */
class ActivityChannelTest extends GraphQLTestCase
{
    private const HEADERS = ['Accept' => 'application/json, text/event-stream'];

    private int $from = 0;

    protected function setUp(): void
    {
        parent::setUp();

        $this->from = (int) ActivityEntry::query()->max('id');
    }

    protected function tearDown(): void
    {
        unset($_ENV[ActivityContext::CHANNEL_VARIABLE]);

        parent::tearDown();
    }

    public function test_the_web_app(): void
    {
        $this->as('owner')->gql('mutation ($id: ID!) { updateTask(id: $id, input: {title: "First"}) { id } }', ['id' => $this->task->id])->assertGraphQLErrorFree();
        $this->as('owner')->gql('mutation ($id: ID!) { updateTask(id: $id, input: {title: "Second"}) { id } }', ['id' => $this->task->id])->assertGraphQLErrorFree();

        [$first, $second] = $this->entries();
        $this->assertSame([ActivityChannel::WEB, null, $this->users['owner']->id, ActorKind::USER], $this->origin($first));
        $this->assertNotSame($first->batch_id, $second->batch_id, 'each request is a group');
    }

    public function test_mcp_with_a_token_of_an_agent_names_the_access_and_not_the_token(): void
    {
        $agent = User::factory()->agent()->create();
        $this->project->members()->attach($agent, ['role_id' => $this->projectRole(ProjectRole::MANAGER)?->id]);
        $token = McpTokens::create($agent, 'cli-mac')->plainTextToken;
        $other = Task::factory()->for($this->todo)->create(['board_position' => 1]);

        $this->callUpdateTasks($token, [['id' => (string) $this->task->id, 'title' => 'Over MCP'], ['id' => (string) $other->id, 'title' => 'As well']]);

        $entries = $this->entries();
        $this->assertCount(2, $entries);
        $this->assertSame([ActivityChannel::MCP, 'cli-mac', $agent->id, ActorKind::AGENT], $this->origin($entries[0]));
        $this->assertSame($entries[0]->batch_id, $entries[1]->batch_id, 'one call is one group');
        $this->assertSame(['title' => [$this->task->title, 'Over MCP']], $entries[0]->changes);

        $this->callUpdateTasks($token, [['id' => (string) $this->task->id, 'title' => 'Over MCP'], ['id' => (string) $other->id, 'title' => 'As well']]);
        $this->assertCount(2, $this->entries(), 'the same call again changes nothing and leaves no entry');
        $this->assertStringNotContainsString(explode('|', $token)[1], ActivityEntry::query()->get()->toJson());
    }

    public function test_the_assistant(): void
    {
        $this->app->make(ToolBridge::class)->call($this->users['owner'], 'update_tasks', ['project_id' => (string) $this->project->id, 'tasks' => [['id' => (string) $this->task->id, 'title' => 'By the assistant']]]);

        $this->assertSame([ActivityChannel::ASSISTANT, null, $this->users['owner']->id, ActorKind::USER], $this->origin($this->entries()[0]));
    }

    public function test_the_console_and_the_scheduler_have_no_account(): void
    {
        $this->task->update(['title' => 'In a command']);
        $this->assertSame([ActivityChannel::CONSOLE, null, null, ActorKind::SYSTEM], $this->origin($this->entries()[0]));

        Event::dispatch(new CommandStarting('schedule:run', new ArrayInput([]), new NullOutput));
        $this->task->update(['title' => 'By the scheduler']);
        $this->assertSame([ActivityChannel::SYSTEM, null, null, ActorKind::SYSTEM], $this->origin($this->entries()[1]));
    }

    public function test_a_command_the_scheduler_starts_as_a_process_inherits_the_mark(): void
    {
        $read = [PHP_BINARY, '-r', 'echo getenv("'.ActivityContext::CHANNEL_VARIABLE.'") ?: "none";'];
        $this->assertSame('none', Process::run($read)->output());

        Event::dispatch(new CommandStarting('schedule:run', new ArrayInput([]), new NullOutput));

        $this->assertSame('system', Process::run($read)->output());
        $this->assertTrue($this->app->providerIsLoaded(ActivityServiceProvider::class));
    }

    /** @param  list<array<string, mixed>>  $tasks */
    private function callUpdateTasks(string $token, array $tasks): void
    {
        $this->withToken($token)->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => [
            'name' => 'update_tasks', 'arguments' => ['project_id' => (string) $this->project->id, 'tasks' => $tasks],
        ]], self::HEADERS)->assertOk()->assertJsonPath('result.isError', false);
    }

    /** @return list<ActivityEntry> */
    private function entries(): array
    {
        return array_values(ActivityEntry::query()->where('id', '>', $this->from)->where('action', 'updated')->orderBy('id')->get()->all());
    }

    /** @return array{ActivityChannel, string|null, int|null, ActorKind} */
    private function origin(ActivityEntry $entry): array
    {
        return [$entry->channel, $entry->access, $entry->actor_id, $entry->actor_kind];
    }
}
