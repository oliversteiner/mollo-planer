<?php

namespace Tests\Feature\Mcp;

use App\Core\Mcp\McpRegistry;
use App\Enums\ProjectRole;
use App\Models\Project;
use App\Models\User;
use App\Support\McpTokens;
use App\Tools\Tool;
use App\Tools\ToolRegistry;
use App\Tools\WhoAmI;
use Illuminate\Contracts\Auth\Authenticatable;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * The MCP framework is neutral, the planner registers its server (Auftrag 154 A). What a client receives with
 * `initialize` is compared with files made before the framework was separated: a difference is a change of behaviour.
 */
class McpRegistrationTest extends McpTestCase
{
    protected function createProject(): Project
    {
        // Fixed IDs: they stand in the first line of the instructions.
        return Project::factory()->withMember($this->member)->create(['id' => 7001, 'name' => 'Podcast']);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function roles(): array
    {
        return ['member' => ['member'], 'admin' => ['admin'], 'agent' => ['agent']];
    }

    #[DataProvider('roles')]
    public function test_the_instructions_are_exactly_the_ones_of_the_fixture(string $role): void
    {
        config(['app.frontend_url' => 'https://planer-test.example.com']);

        $result = $this->initialize($this->account($role));

        $this->assertSame('mollo-planer', $result['serverInfo']['name']);
        $this->assertSame('2.0.0', $result['serverInfo']['version']);
        $this->assertStringEqualsFile(base_path("tests/Fixtures/mcp-instructions-{$role}.txt"), $result['instructions']);
    }

    /** Another app of the kit: its own name, text and tools, nothing of the planner. */
    public function test_another_app_registers_its_own_server(): void
    {
        $this->app->instance(McpRegistry::class, new McpRegistry(
            name: 'club-db',
            version: '1.0.0',
            instructions: fn (?Authenticatable $user): string => 'Club for account '.$user?->getAuthIdentifier(),
            tools: [WhoAmI::class],
        ));

        $result = $this->initialize($this->member);

        $this->assertSame(['club-db', '1.0.0'], [$result['serverInfo']['name'], $result['serverInfo']['version']]);
        $this->assertSame("Club for account {$this->member->id}", $result['instructions']);
        $this->assertSame(['whoami'], array_map(fn (Tool $tool): string => $tool->name(), ToolRegistry::all()));
        $this->assertNull(ToolRegistry::find('export_plan'));
    }

    private function account(string $role): User
    {
        $account = match ($role) {
            'member' => User::factory(),
            'admin' => User::factory()->admin(),
            default => User::factory()->agent(),
        };
        $user = $account->create(['name' => ucfirst($role).' Example', 'email' => "{$role}@example.ch"]);

        Project::factory()->withMember($user, ProjectRole::MEMBER)->create(['id' => 7002, 'name' => 'Second']);

        return $user;
    }

    /**
     * @return array{serverInfo: array{name: string, version: string}, instructions: string}
     */
    private function initialize(User $user): array
    {
        $token = McpTokens::create($user, 'Claude')->plainTextToken;

        return $this->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'initialize', 'params' => ['protocolVersion' => '2025-03-26', 'capabilities' => new \stdClass, 'clientInfo' => ['name' => 'test', 'version' => '1']]], [
            'Accept' => 'application/json, text/event-stream',
            'Authorization' => "Bearer {$token}",
        ])->assertOk()->json('result');
    }
}
