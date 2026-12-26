<?php

namespace Tests\Feature\GraphQL;

use App\Assistant\ToolBridge;
use App\Core\Agents\AgentProfile;
use App\Core\Agents\AgentTemplate;
use App\Core\Agents\ShippedAgentTemplates;
use App\Core\Rights\CoreRight;
use App\Enums\ProjectRole;
use App\Enums\UserRole;
use App\Models\Project;
use App\Models\Role;
use App\Models\Task;
use App\Models\Todo;
use App\Models\User;
use App\Notifications\AgentAccessChange;
use App\Services\ProjectMembership;
use App\Support\McpTokens;
use App\Support\Rights;
use App\Support\StrongAuthentication;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Agents with a persona (Auftrag 76 B, C, E): the right agents.manage, creating an agent from a template in one
 * transaction, its projects, deactivating it and the launch configuration for the CLI.
 */
class AgentsTest extends GraphQLTestCase
{
    private const CREATE = 'mutation ($input: CreateAgentInput!) { createAgent(input: $input) { id name email agent { roleLabel defaultModel hasProfile template { key } templateCopiedAt projects { id } newToken { plainTextToken token { name } } } } }';

    private const AGENTS = '{ agents { id name identifier slug hasProfile isActive roleLabel defaultModel template { id name } templateCopiedAt projects { id name } accessState lastActiveAt apiTokens { id } } }';

    private const SET_PROJECTS = 'mutation ($id: ID!, $add: [ID!]!, $remove: [ID!]!) { setAgentProjects(agentId: $id, add: $add, remove: $remove) { agent { projects { id } } results { projectId action ok code message } } }';

    private const LAUNCH = '{ agentLaunchConfig { mcpUrl sharedRules agents { id name identifier slug isActive roleLabel templateName defaultModel tool instructions startPrompt projects { id name } } } }';

    private AgentTemplate $coder;

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();
        ShippedAgentTemplates::sync();
        $this->coder = AgentTemplate::query()->where('key', 'coder')->firstOrFail();
    }

    /** A strong session and a password confirmed a moment ago. */
    private function confirmed(string $name): static
    {
        return $this->as($name)->withSession([
            StrongAuthentication::SESSION_KEY => (string) $this->users[$name]->id,
            'auth.password_confirmed_at' => time(),
        ]);
    }

    /** The Projektleitung gets the function «Agenten», but not users.manage. */
    private function grantAgentsToProjektleitung(): void
    {
        DB::table('role_functions')->insert([
            'role_id' => Role::idOf(Role::SCOPE_SYSTEM, UserRole::PROJEKTLEITUNG),
            'function_id' => DB::table('functions')->where(['scope' => 'system', 'key' => 'agents'])->value('id'),
        ]);
        Rights::clearCache();
    }

    private function agent(string $name = 'Bob'): User
    {
        $agent = User::factory()->agent()->create(['name' => $name, 'email' => mb_strtolower($name).'@agent.invalid']);
        (new AgentProfile(['role_label' => 'Coder', 'default_model' => 'sonnet', 'tool' => 'claude_code']))
            ->forceFill(['user_id' => $agent->id])->save();

        return $agent;
    }

    // B. The right

    public function test_admins_have_agents_manage_and_agent_accounts_never_even_with_an_admin_role(): void
    {
        $this->assertTrue(Rights::allows($this->users['admin'], CoreRight::AGENTS_MANAGE));
        $this->assertFalse(Rights::allows($this->users['owner'], CoreRight::AGENTS_MANAGE));

        $agent = User::factory()->agent()->admin()->create();
        $this->assertFalse(Rights::allows($agent, CoreRight::AGENTS_MANAGE));
        $this->assertNotContains(CoreRight::AGENTS_MANAGE, Rights::rightsOf($agent));
        $this->assertTrue(Rights::allows($agent, CoreRight::USERS_MANAGE), 'the role is an admin role; only agents.manage is held back');
    }

    public function test_agents_manage_is_enough_without_users_manage(): void
    {
        $this->grantAgentsToProjektleitung();
        $this->assertFalse(Rights::allows($this->users['projektleitung'], CoreRight::USERS_MANAGE));
        $this->agent();

        $this->as('projektleitung')->gql(self::AGENTS)->assertJsonPath('data.agents.0.name', 'Bob');
        $this->confirmed('projektleitung')->gql(self::CREATE, ['input' => ['name' => 'Clara', 'templateId' => $this->coder->id]])
            ->assertJsonPath('data.createAgent.agent.roleLabel', 'Coder');
        $this->as('projektleitung')->gql(self::LAUNCH)->assertJsonCount(2, 'data.agentLaunchConfig.agents');
    }

    /**
     * @return array<string, array{0: string, 1: \Closure}>
     */
    public static function operations(): array
    {
        return [
            'agents' => ['{ agents { id } }', fn (self $test) => []],
            'agent' => ['query ($id: ID!) { agent(id: $id) { id } }', fn (self $test) => ['id' => $test->agent()->id]],
            'agentTemplates' => ['{ agentTemplates { id } }', fn (self $test) => []],
            'agentTemplate' => ['query ($id: ID!) { agentTemplate(id: $id) { id } }', fn (self $test) => ['id' => $test->coder->id]],
            'agentSharedRules' => ['{ agentSharedRules { startPrompt } }', fn (self $test) => []],
            'agentModels' => ['{ agentModels }', fn (self $test) => []],
            'agentLaunchConfig' => ['{ agentLaunchConfig { mcpUrl } }', fn (self $test) => []],
            'createAgent' => ['mutation { createAgent(input: {name: "Neu"}) { id } }', fn (self $test) => []],
            'updateAgentProfile' => ['mutation ($id: ID!) { updateAgentProfile(agentId: $id, input: {roleLabel: "X"}) { id } }', fn (self $test) => ['id' => $test->agent()->id]],
            'setAgentProjects' => ['mutation ($id: ID!, $p: ID!) { setAgentProjects(agentId: $id, add: [$p]) { results { ok } } }', fn (self $test) => ['id' => $test->agent()->id, 'p' => $test->project->id]],
            'deactivateAgent' => ['mutation ($id: ID!) { deactivateAgent(agentId: $id) { id } }', fn (self $test) => ['id' => $test->agent()->id]],
            'reactivateAgent' => ['mutation ($id: ID!) { reactivateAgent(agentId: $id) { id } }', fn (self $test) => ['id' => $test->agent()->id]],
            'upsertAgentTemplate' => ['mutation { upsertAgentTemplate(input: {name: "X1", description: "Text", defaultModel: "opus"}) { id } }', fn (self $test) => []],
            'deleteAgentTemplate' => ['mutation ($id: ID!) { deleteAgentTemplate(id: $id) { id } }', fn (self $test) => ['id' => $test->coder->id]],
            'resetAgentTemplate' => ['mutation ($id: ID!) { resetAgentTemplate(id: $id) { id } }', fn (self $test) => ['id' => $test->coder->id]],
            'updateAgentSharedRules' => ['mutation { updateAgentSharedRules(input: {startPrompt: "Los"}) { startPrompt } }', fn (self $test) => []],
        ];
    }

    #[DataProvider('operations')]
    public function test_without_the_right_every_operation_is_refused_and_changes_nothing(string $operation, \Closure $variables): void
    {
        $variables = $variables($this);
        $before = $this->counts();

        // The owner of a project, with a confirmed password: the right is missing, nothing else.
        $this->confirmed('owner')->gql($operation, $variables)->assertGraphQLErrorMessage('You are not allowed to do this.');

        $this->assertSame($before, $this->counts());
    }

    /**
     * @return array<string, int>
     */
    private function counts(): array
    {
        return [
            'users' => User::query()->count(),
            'deactivated' => User::query()->whereNotNull('deactivated_at')->count(),
            'profiles' => AgentProfile::query()->count(),
            'roles' => AgentProfile::query()->whereNotNull('role_label')->where('role_label', '!=', 'Coder')->count(),
            'templates' => AgentTemplate::query()->count(),
            'members' => DB::table('project_user')->count(),
            'settings' => DB::table('app_settings')->count(),
        ];
    }

    public function test_an_agent_account_gets_nothing_from_graphql(): void
    {
        $agent = User::factory()->agent()->admin()->create();

        $this->actingAs($agent)->withSession([StrongAuthentication::SESSION_KEY => (string) $agent->id])
            ->gql('{ agentLaunchConfig { mcpUrl } }')
            ->assertForbidden();
    }

    // C. Agents

    public function test_create_copies_the_template_into_the_profile_and_adds_the_projects_as_agent(): void
    {
        $other = Project::factory()->withMember($this->users['admin'], ProjectRole::OWNER)->create();

        $response = $this->confirmed('admin')->gql(self::CREATE, ['input' => [
            'name' => 'Bob', 'templateId' => $this->coder->id, 'projectIds' => [$this->project->id, $other->id],
        ]])->assertJsonPath('data.createAgent.email', 'bob@agent.invalid')
            ->assertJsonPath('data.createAgent.agent.hasProfile', true)
            ->assertJsonPath('data.createAgent.agent.roleLabel', 'Coder')
            ->assertJsonPath('data.createAgent.agent.defaultModel', 'sonnet')
            ->assertJsonPath('data.createAgent.agent.template.key', 'coder')
            ->assertJsonPath('data.createAgent.agent.newToken', null);

        $agent = User::query()->findOrFail($response->json('data.createAgent.id'));
        $this->assertTrue($agent->isAgent());
        $this->assertSame(ProjectRole::AGENT->value, $this->project->roleOf($agent)?->key);
        $this->assertSame(ProjectRole::AGENT->value, $other->roleOf($agent)?->key);
        $this->assertEquals($this->coder->instructions, $agent->agentProfile->instructions);
        $this->assertSame(0, $agent->tokens()->count());
    }

    public function test_a_change_of_the_template_does_not_change_the_agent(): void
    {
        $id = $this->confirmed('admin')->gql(self::CREATE, ['input' => ['name' => 'Bob', 'templateId' => $this->coder->id]])
            ->json('data.createAgent.id');

        $this->as('admin')->gql('mutation ($id: ID!, $doc: RichText) { upsertAgentTemplate(id: $id, input: {name: "Coder", roleLabel: "Neu", description: "Neu", instructions: $doc, defaultModel: "haiku"}) { id } }', [
            'id' => $this->coder->id, 'doc' => $this->doc('Neuer Text'),
        ])->assertJsonPath('data.upsertAgentTemplate.id', (string) $this->coder->id);

        $profile = AgentProfile::query()->where('user_id', $id)->firstOrFail();
        $this->assertSame('Coder', $profile->role_label);
        $this->assertSame('sonnet', $profile->default_model);
        $this->assertStringNotContainsString('Neuer Text', json_encode($profile->instructions));
    }

    public function test_create_leaves_nothing_behind_when_one_project_is_refused(): void
    {
        $this->grantAgentsToProjektleitung();
        $foreign = Project::factory()->withMember($this->users['owner'], ProjectRole::OWNER)->create();
        $own = Project::factory()->withMember($this->users['projektleitung'], ProjectRole::OWNER)->create();
        $before = [User::query()->count(), AgentProfile::query()->count(), DB::table('project_user')->count()];

        // Account and profile are written, then the second membership is refused: everything goes back.
        $this->confirmed('projektleitung')->gql(self::CREATE, ['input' => ['name' => 'Bob', 'projectIds' => [$own->id, $foreign->id]]])
            ->assertGraphQLErrorMessage('You are not allowed to do this.');

        $this->assertSame($before, [User::query()->count(), AgentProfile::query()->count(), DB::table('project_user')->count()]);
        Notification::assertNothingSent();
    }

    public function test_create_without_template_and_with_an_unknown_model_or_project(): void
    {
        $this->confirmed('admin')->gql(self::CREATE, ['input' => ['name' => 'Leer']])
            ->assertJsonPath('data.createAgent.agent.hasProfile', true)
            ->assertJsonPath('data.createAgent.agent.template', null)
            ->assertJsonPath('data.createAgent.agent.defaultModel', 'sonnet');

        $this->confirmed('admin')->gql(self::CREATE, ['input' => ['name' => 'Neu', 'defaultModel' => 'gpt']])
            ->assertGraphQLValidationKeys(['input.defaultModel']);
        $this->confirmed('admin')->gql(self::CREATE, ['input' => ['name' => 'Neu', 'projectIds' => [999999]]])
            ->assertGraphQLValidationKeys(['input.projectIds']);
    }

    public function test_create_needs_a_recent_password_confirmation(): void
    {
        $this->as('admin')->gql(self::CREATE, ['input' => ['name' => 'Bob']])->assertGraphQLValidationKeys(['password']);
        $this->assertFalse(User::query()->where('is_agent', true)->exists());
    }

    public function test_create_with_a_token_shows_it_once(): void
    {
        $response = $this->confirmed('admin')->gql(self::CREATE, ['input' => ['name' => 'Jürg', 'createToken' => true]])
            ->assertJsonPath('data.createAgent.agent.newToken.token.name', 'MOLLOPLANER_JUERG_TOKEN');

        $this->assertNotEmpty($response->json('data.createAgent.agent.newToken.plainTextToken'));
        $this->as('admin')->gql(self::AGENTS)->assertJsonPath('data.agents.0.accessState', 'ACTIVE');
        $this->assertStringNotContainsString('plainTextToken', $this->as('admin')->gql(self::AGENTS)->getContent());
    }

    public function test_the_list_shows_only_projects_the_reader_sees(): void
    {
        $this->grantAgentsToProjektleitung();
        $agent = $this->agent();
        $own = Project::factory()->withMember($this->users['projektleitung'], ProjectRole::OWNER)->withMember($agent, ProjectRole::AGENT)->create(['name' => 'Eigenes']);
        Project::factory()->withMember($this->users['owner'], ProjectRole::OWNER)->withMember($agent, ProjectRole::AGENT)->create(['name' => 'Fremdes']);

        $this->as('projektleitung')->gql(self::AGENTS)->assertJsonPath('data.agents.0.projects', [['id' => (string) $own->id, 'name' => 'Eigenes']]);
        $this->as('projektleitung')->gql(self::LAUNCH)->assertJsonPath('data.agentLaunchConfig.agents.0.projects', [['id' => (string) $own->id, 'name' => 'Eigenes']]);
        $this->as('admin')->gql(self::AGENTS)->assertJsonCount(2, 'data.agents.0.projects');
    }

    public function test_agents_made_before_have_no_profile_and_get_one_on_update(): void
    {
        $old = User::factory()->agent()->create(['name' => 'Alt']);

        $this->as('admin')->gql(self::AGENTS)->assertJsonPath('data.agents.0.hasProfile', false)->assertJsonPath('data.agents.0.roleLabel', null);

        $this->as('admin')->gql('mutation ($id: ID!, $doc: RichText, $t: ID) { updateAgentProfile(agentId: $id, input: {name: "Neu", roleLabel: "Doku", instructions: $doc, defaultModel: "opus", startPrompt: "{name}, los.", templateId: $t}) { name hasProfile roleLabel defaultModel startPrompt template { key } instructions } }', [
            'id' => $old->id, 'doc' => $this->doc('Schreibe klar.'), 't' => $this->coder->id,
        ])->assertJsonPath('data.updateAgentProfile.name', 'Neu')
            ->assertJsonPath('data.updateAgentProfile.hasProfile', true)
            ->assertJsonPath('data.updateAgentProfile.roleLabel', 'Doku')
            ->assertJsonPath('data.updateAgentProfile.defaultModel', 'opus')
            ->assertJsonPath('data.updateAgentProfile.template.key', 'coder')
            ->assertJsonPath('data.updateAgentProfile.instructions', $this->doc('Schreibe klar.'));

        $this->assertSame(mb_strtolower($old->email), mb_strtolower($old->fresh()->email), 'the identifier stays');
    }

    public function test_update_refuses_a_person_and_too_long_instructions(): void
    {
        $this->as('admin')->gql('mutation ($id: ID!) { updateAgentProfile(agentId: $id, input: {roleLabel: "X"}) { id } }', ['id' => $this->users['member']->id])
            ->assertJsonPath('errors.0.extensions.code', 'NOT_AN_AGENT');

        $this->as('admin')->gql('mutation ($id: ID!, $doc: RichText) { updateAgentProfile(agentId: $id, input: {instructions: $doc}) { id } }', [
            'id' => $this->agent()->id, 'doc' => $this->doc(str_repeat('x', 20001)),
        ])->assertGraphQLValidationKeys(['input.instructions']);
    }

    public function test_set_projects_names_the_outcome_per_project_and_leaves_foreign_memberships(): void
    {
        $this->grantAgentsToProjektleitung();
        $agent = $this->agent();
        $own = Project::factory()->withMember($this->users['projektleitung'], ProjectRole::OWNER)->create();
        $foreign = Project::factory()->withMember($this->users['owner'], ProjectRole::OWNER)->withMember($agent, ProjectRole::AGENT)->create();
        $archived = Project::factory()->withMember($this->users['projektleitung'], ProjectRole::OWNER)->create(['archived_at' => now()]);

        $results = $this->as('projektleitung')->gql(self::SET_PROJECTS, [
            'id' => $agent->id, 'add' => [$own->id, $archived->id, 999999], 'remove' => [$foreign->id],
        ])->json('data.setAgentProjects.results');

        $this->assertSame(['ADD', true, null], [$results[0]['action'], $results[0]['ok'], $results[0]['code']]);
        $this->assertSame('ARCHIVED', $results[1]['code']);
        $this->assertSame('NOT_FOUND', $results[2]['code']);
        // A project the person cannot see answers like one that does not exist.
        $this->assertSame(['REMOVE', false, 'NOT_FOUND'], [$results[3]['action'], $results[3]['ok'], $results[3]['code']]);

        $this->assertSame(ProjectRole::AGENT->value, $own->roleOf($agent)?->key);
        $this->assertNotNull($foreign->roleOf($agent), 'the membership the person does not manage stays');

        $this->as('projektleitung')->gql(self::SET_PROJECTS, ['id' => $agent->id, 'add' => [], 'remove' => [$own->id]])
            ->assertJsonPath('data.setAgentProjects.results.0.ok', true)
            ->assertJsonPath('data.setAgentProjects.agent.projects', []);
    }

    public function test_an_agent_taken_out_of_a_project_keeps_its_tasks_and_a_person_loses_them(): void
    {
        $this->grantAgentsToProjektleitung();
        $agent = $this->agent();
        $person = $this->users['member'];
        $project = Project::factory()
            ->withMember($this->users['projektleitung'], ProjectRole::OWNER)
            ->withMember($agent, ProjectRole::AGENT)
            ->withMember($person, ProjectRole::MEMBER)
            ->create();
        $todo = Todo::factory()->for($project->milestones()->create(['title' => '1.0', 'sort' => 0]))->create();
        $agentTask = Task::factory()->for($todo)->create(['assigned_user_id' => $agent->id]);
        $personTask = Task::factory()->for($todo)->create(['assigned_user_id' => $person->id]);

        // Way 1: setAgentProjects.
        $this->as('projektleitung')->gql(self::SET_PROJECTS, ['id' => $agent->id, 'add' => [], 'remove' => [$project->id]])
            ->assertJsonPath('data.setAgentProjects.results.0.ok', true);
        $this->assertNull($project->fresh()->roleOf($agent));
        $this->assertSame($agent->id, $agentTask->fresh()->assigned_user_id, 'the agent keeps its task');

        // Way 2: Projekt › Mitglieder (removeProjectMember), the same rule; a person still loses the tasks.
        $project->members()->attach($agent, ['role_id' => ProjectMembership::agentRole()->id]);
        $remove = 'mutation ($p: ID!, $u: ID!) { removeProjectMember(projectId: $p, userId: $u) { id } }';
        $this->as('projektleitung')->gql($remove, ['p' => $project->id, 'u' => $agent->id])->assertJsonMissingPath('errors');
        $this->as('projektleitung')->gql($remove, ['p' => $project->id, 'u' => $person->id])->assertJsonMissingPath('errors');

        $this->assertSame($agent->id, $agentTask->fresh()->assigned_user_id);
        $this->assertNull($personTask->fresh()->assigned_user_id);
    }

    public function test_deactivate_revokes_the_accesses_and_reactivate_keeps_them_revoked(): void
    {
        $agent = $this->agent();
        $agent->tokens()->delete();
        $plain = McpTokens::createForAgent($agent, 'Bob')->plainTextToken;
        $this->project->members()->attach($agent, ['role_id' => Role::idOf(Role::SCOPE_PROJECT, ProjectRole::AGENT)]);

        $this->as('admin')->gql('mutation ($id: ID!) { deactivateAgent(agentId: $id) { id } }', ['id' => $agent->id])
            ->assertGraphQLValidationKeys(['password']);

        $this->confirmed('admin')->gql('mutation ($id: ID!) { deactivateAgent(agentId: $id) { isActive deactivatedAt accessState projects { id } } }', ['id' => $agent->id])
            ->assertJsonPath('data.deactivateAgent.isActive', false)
            ->assertJsonPath('data.deactivateAgent.accessState', 'NONE')
            ->assertJsonPath('data.deactivateAgent.projects.0.id', (string) $this->project->id);

        $this->app['auth']->forgetGuards();
        $this->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'], [
            'Accept' => 'application/json, text/event-stream', 'Authorization' => "Bearer {$plain}",
        ])->assertUnauthorized();

        $this->confirmed('admin')->gql('mutation ($id: ID!) { createAgentToken(userId: $id, name: "Neu") { plainTextToken } }', ['id' => $agent->id])
            ->assertJsonPath('errors.0.extensions.code', 'AGENT_DEACTIVATED');

        $this->as('admin')->gql('mutation ($id: ID!) { reactivateAgent(agentId: $id) { isActive accessState } }', ['id' => $agent->id])
            ->assertJsonPath('data.reactivateAgent.isActive', true)
            ->assertJsonPath('data.reactivateAgent.accessState', 'NONE');
        $this->assertSame(0, $agent->tokens()->count());
    }

    public function test_a_deactivated_account_with_a_token_left_gets_no_mcp_access(): void
    {
        $agent = $this->agent();
        $plain = McpTokens::createForAgent($agent, 'Bob')->plainTextToken;
        $agent->forceFill(['deactivated_at' => now()])->save();

        $this->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'], [
            'Accept' => 'application/json, text/event-stream', 'Authorization' => "Bearer {$plain}",
        ])->assertUnauthorized();
    }

    public function test_the_list_of_agents_costs_a_fixed_number_of_queries(): void
    {
        $count = function (int $agents): int {
            User::query()->where('is_agent', true)->delete();
            foreach (range(1, $agents) as $number) {
                $agent = $this->agent("Agent{$number}");
                McpTokens::createForAgent($agent, 'A');
                $this->project->members()->attach($agent, ['role_id' => Role::idOf(Role::SCOPE_PROJECT, ProjectRole::AGENT)]);
                AgentProfile::query()->where('user_id', $agent->id)->update(['template_id' => $this->coder->id]);
            }

            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->as('admin')->gql(self::AGENTS)->assertJsonCount($agents, 'data.agents');
            $queries = count(DB::getQueryLog());
            DB::disableQueryLog();

            return $queries;
        };

        $count(1); // the first request fills the cache of the rights
        $this->assertSame($count(5), $count(50));
    }

    // E. Launch configuration

    public function test_the_launch_configuration_has_markdown_and_no_secret(): void
    {
        $id = $this->confirmed('admin')->gql(self::CREATE, ['input' => [
            'name' => 'Bob', 'templateId' => $this->coder->id, 'projectIds' => [$this->project->id], 'createToken' => true,
        ]])->json('data.createAgent.id');
        $token = User::query()->findOrFail($id)->tokens()->firstOrFail();
        $locale = ShippedAgentTemplates::installationLocale();

        $response = $this->as('admin')->gql(self::LAUNCH)
            ->assertJsonPath('data.agentLaunchConfig.mcpUrl', rtrim((string) config('app.url'), '/').'/mcp')
            ->assertJsonPath('data.agentLaunchConfig.agents.0.slug', 'bob')
            ->assertJsonPath('data.agentLaunchConfig.agents.0.templateName', 'Coder')
            ->assertJsonPath('data.agentLaunchConfig.agents.0.tool', 'claude_code')
            ->assertJsonPath('data.agentLaunchConfig.agents.0.startPrompt', str_replace('{name}', 'Bob', (string) __('agents.shared_rules.start_prompt', [], $locale)))
            ->assertJsonPath('data.agentLaunchConfig.agents.0.projects.0.name', 'Mollo Planer');

        $this->assertSame((string) __('agents.templates.shipped.coder.instructions', [], $locale), trim($response->json('data.agentLaunchConfig.agents.0.instructions')));
        $this->assertSame((string) __('agents.shared_rules.instructions', [], $locale), trim($response->json('data.agentLaunchConfig.sharedRules')));
        $keys = [];
        $data = $response->json('data');
        array_walk_recursive($data, function ($value, $key) use (&$keys): void {
            $keys[] = (string) $key;
        });
        $this->assertEmpty(array_filter($keys, fn (string $key): bool => stripos($key, 'token') !== false), 'no field of the answer holds a token');
        $this->assertStringNotContainsString($token->token, $response->getContent());

        // The schema has no field for a token here: asking for one is an error, not an empty value.
        $this->as('admin')->gql('{ agentLaunchConfig { agents { token } } }')->assertJsonPath('data', null)->assertSee('Cannot query field \"token\" on type \"AgentLaunchEntry\"', false);
    }

    /**
     * @param  array<string, mixed>  $params
     */
    private function mcp(User $user, string $method, array $params = [], bool $ok = true): TestResponse
    {
        $this->app['auth']->forgetGuards();
        $token = McpTokens::create($user, 'CLI')->plainTextToken;

        $response = $this->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => $method] + ($params === [] ? [] : ['params' => $params]), [
            'Accept' => 'application/json, text/event-stream', 'Authorization' => "Bearer {$token}",
        ]);

        return $ok ? $response->assertOk() : $response;
    }

    public function test_the_mcp_tool_gives_the_launch_configuration_only_with_the_right(): void
    {
        $this->agent();
        $this->agent('Clara');

        $tools = collect($this->mcp($this->users['admin'], 'tools/list')->json('result.tools'))->pluck('name');
        $this->assertContains('agent_launch_config', $tools);

        $text = $this->mcp($this->users['admin'], 'tools/call', ['name' => 'agent_launch_config', 'arguments' => ['agent' => 'clara']])
            ->json('result.content.0.text');
        $config = json_decode((string) $text, true);
        $this->assertSame(['clara'], array_column($config['agents'], 'slug'));
        $this->assertSame(rtrim((string) config('app.url'), '/').'/mcp', $config['mcpUrl']);
        $this->assertStringNotContainsString('plainTextToken', (string) $text);

        // Not offered without the right, and refused when called anyway; an agent account never sees it.
        $this->assertNotContains('agent_launch_config', collect($this->mcp($this->users['owner'], 'tools/list')->json('result.tools'))->pluck('name'));
        $this->assertNotContains('agent_launch_config', collect($this->mcp(User::factory()->agent()->admin()->create(), 'tools/list')->json('result.tools'))->pluck('name'));
        $refused = $this->mcp($this->users['owner'], 'tools/call', ['name' => 'agent_launch_config', 'arguments' => (object) []], ok: false);
        $this->assertStringNotContainsString('mcpUrl', $refused->getContent());
    }

    /** @param  array<string, mixed>  $arguments */
    private function tool(User $user, string $name, array $arguments, bool $ok = true): TestResponse
    {
        return $this->mcp($user, 'tools/call', ['name' => $name, 'arguments' => $arguments], $ok);
    }

    public function test_the_command_line_tool_makes_and_revokes_an_access_of_an_agent_with_the_password(): void
    {
        $agent = $this->agent();

        $answer = $this->tool($this->users['admin'], 'create_agent_token', ['agent' => 'BOB', 'name' => 'cli-mac', 'password' => 'password']);
        $this->assertNotTrue($answer->json('result.isError'));
        $made = json_decode((string) $answer->json('result.content.0.text'), true);
        $this->assertSame('bob', $made['agent']['slug']);
        $this->assertSame('cli-mac', $made['name']);
        $this->assertStringContainsString('|', $made['token']);

        // The new access works for the agent itself, and only as the agent.
        $this->app['auth']->forgetGuards();
        $whoami = $this->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => 'whoami', 'arguments' => (object) []]], [
            'Accept' => 'application/json, text/event-stream', 'Authorization' => "Bearer {$made['token']}",
        ])->assertOk();
        $this->assertSame((string) $agent->id, json_decode((string) $whoami->json('result.content.0.text'), true)['id']);

        // As with the GraphQL mutation: the admins hear of it.
        Notification::assertSentTo($this->users['admin'], AgentAccessChange::class);

        $revoked = $this->tool($this->users['admin'], 'revoke_agent_token', ['agent' => 'bob', 'token_id' => $made['token_id'], 'password' => 'password']);
        $this->assertTrue(json_decode((string) $revoked->json('result.content.0.text'), true)['revoked']);
        $this->assertSame(0, $agent->tokens()->count());
    }

    public function test_the_access_needs_the_right_password_and_wrong_ones_are_limited(): void
    {
        $agent = $this->agent();

        for ($i = 0; $i < 5; $i++) {
            $wrong = $this->tool($this->users['admin'], 'create_agent_token', ['agent' => 'bob', 'name' => 'cli-mac', 'password' => 'nope'], ok: false);
            $this->assertStringContainsString('password is wrong', $wrong->getContent());
            $this->assertStringNotContainsString('nope', $wrong->getContent());
        }

        // The sixth try is refused even with the right password.
        $limited = $this->tool($this->users['admin'], 'create_agent_token', ['agent' => 'bob', 'name' => 'cli-mac', 'password' => 'password'], ok: false);
        $this->assertStringContainsString('Too many wrong passwords', $limited->getContent());
        $this->assertSame(0, $agent->tokens()->count());
    }

    public function test_the_access_tools_are_only_for_the_right_and_never_for_the_assistant(): void
    {
        $this->agent();

        $this->assertContains('create_agent_token', collect($this->mcp($this->users['admin'], 'tools/list')->json('result.tools'))->pluck('name'));
        $this->assertNotContains('create_agent_token', collect($this->mcp($this->users['owner'], 'tools/list')->json('result.tools'))->pluck('name'));
        $this->assertNotContains('revoke_agent_token', collect($this->mcp(User::factory()->agent()->admin()->create(), 'tools/list')->json('result.tools'))->pluck('name'));

        $refused = $this->tool($this->users['owner'], 'create_agent_token', ['agent' => 'bob', 'name' => 'cli-mac', 'password' => 'password'], ok: false);
        $this->assertStringNotContainsString('"token"', $refused->getContent());

        // Unknown agent: nothing made.
        $unknown = $this->tool($this->users['admin'], 'create_agent_token', ['agent' => 'kim', 'name' => 'cli-mac', 'password' => 'password'], ok: false);
        $this->assertStringContainsString('No agent with this identifier', $unknown->getContent());

        $bridge = app(ToolBridge::class);
        $this->assertNotContains('create_agent_token', array_column($bridge->definitions(), 'name'));
        $this->assertTrue($bridge->call($this->users['admin'], 'create_agent_token', ['agent' => 'bob', 'name' => 'x1', 'password' => 'password'])->isError());
    }
}
