<?php

namespace Tests\Feature\GraphQL;

use App\Core\Agents\AgentProfile;
use App\Core\Agents\AgentTemplate;
use App\Core\Agents\ShippedAgentTemplates;
use App\Models\User;

/**
 * Templates of agents and the shared rules (Auftrag 76 A, D): the built-in templates are written once and never
 * overwritten, a changed one is marked and can be reset, own ones can be deleted while the agents keep their copy.
 */
class AgentTemplatesTest extends GraphQLTestCase
{
    private const TEMPLATES = '{ agentTemplates { id key name roleLabel description defaultModel tool isBuiltin isModified agentCount } }';

    private const UPSERT = 'mutation ($id: ID, $input: AgentTemplateInput!) { upsertAgentTemplate(id: $id, input: $input) { id key name isBuiltin isModified agentCount } }';

    public function test_the_sync_creates_the_four_built_in_templates_once_and_overwrites_nothing(): void
    {
        $this->artisan('agents:sync-templates')->expectsOutputToContain('coordinator, coder, ux, docs')->assertSuccessful();

        $coder = AgentTemplate::query()->where('key', 'coder')->firstOrFail();
        $coder->update(['description' => 'Eigene Beschreibung']);
        AgentTemplate::query()->where('key', 'docs')->delete();

        $this->artisan('agents:sync-templates')->expectsOutputToContain('docs')->assertSuccessful();
        $this->artisan('agents:sync-templates')->expectsOutputToContain('nothing missing')->assertSuccessful();

        $this->assertSame(4, AgentTemplate::query()->where('is_builtin', true)->count());
        $this->assertSame('Eigene Beschreibung', $coder->fresh()->description);
        $this->assertSame(['coordinator', 'coder', 'ux', 'docs'], AgentTemplate::query()->where('is_builtin', true)->orderBy('sort')->pluck('key')->all());
    }

    public function test_the_list_marks_changed_built_in_templates_and_counts_their_agents(): void
    {
        ShippedAgentTemplates::sync();
        $coder = AgentTemplate::query()->where('key', 'coder')->firstOrFail();
        $agent = User::factory()->agent()->create();
        (new AgentProfile(['default_model' => 'sonnet', 'tool' => 'claude_code']))->forceFill(['user_id' => $agent->id, 'template_id' => $coder->id])->save();

        $list = collect($this->as('admin')->gql(self::TEMPLATES)->json('data.agentTemplates'))->keyBy('key');
        $this->assertSame([false, true, 1], [$list['coder']['isModified'], $list['coder']['isBuiltin'], $list['coder']['agentCount']]);
        $this->assertSame('claude_code', $list['coder']['tool']);

        $this->as('admin')->gql(self::UPSERT, ['id' => $coder->id, 'input' => ['name' => 'Coder', 'roleLabel' => 'Coder', 'description' => 'Anders', 'defaultModel' => $coder->default_model, 'instructions' => $coder->instructions]])
            ->assertJsonPath('data.upsertAgentTemplate.isModified', true)
            ->assertJsonPath('data.upsertAgentTemplate.key', 'coder');

        $this->as('admin')->gql('mutation ($id: ID!) { resetAgentTemplate(id: $id) { description isModified } }', ['id' => $coder->id])
            ->assertJsonPath('data.resetAgentTemplate.isModified', false)
            ->assertJsonPath('data.resetAgentTemplate.description', __('agents.templates.shipped.coder.description', [], ShippedAgentTemplates::installationLocale()));
    }

    public function test_own_templates_are_created_and_deleted_the_agents_keep_their_copy(): void
    {
        ShippedAgentTemplates::sync();

        $id = $this->as('admin')->gql(self::UPSERT, ['input' => ['name' => 'Tester', 'description' => 'Prüft alles.', 'defaultModel' => 'haiku', 'instructions' => $this->doc('Teste.')]])
            ->assertJsonPath('data.upsertAgentTemplate.isBuiltin', false)
            ->assertJsonPath('data.upsertAgentTemplate.key', null)
            ->assertJsonPath('data.upsertAgentTemplate.isModified', false)
            ->json('data.upsertAgentTemplate.id');

        $agent = User::factory()->agent()->create();
        (new AgentProfile(['default_model' => 'haiku', 'tool' => 'claude_code', 'instructions' => $this->doc('Teste.')]))->forceFill(['user_id' => $agent->id, 'template_id' => $id])->save();

        $this->as('admin')->gql('mutation ($id: ID!) { resetAgentTemplate(id: $id) { id } }', ['id' => $id])
            ->assertJsonPath('errors.0.extensions.code', 'TEMPLATE_NOT_BUILTIN');

        $this->as('admin')->gql('mutation ($id: ID!) { deleteAgentTemplate(id: $id) { name agentCount } }', ['id' => $id])
            ->assertJsonPath('data.deleteAgentTemplate.name', 'Tester')
            ->assertJsonPath('data.deleteAgentTemplate.agentCount', 1);

        $profile = $agent->agentProfile()->firstOrFail();
        $this->assertNull($profile->template_id);
        $this->assertEquals($this->doc('Teste.'), $profile->instructions);
    }

    public function test_built_in_templates_are_not_deleted_and_the_input_is_checked(): void
    {
        ShippedAgentTemplates::sync();
        $coordinator = AgentTemplate::query()->where('key', 'coordinator')->firstOrFail();

        $this->as('admin')->gql('mutation ($id: ID!) { deleteAgentTemplate(id: $id) { id } }', ['id' => $coordinator->id])
            ->assertJsonPath('errors.0.extensions.code', 'TEMPLATE_BUILTIN');
        $this->assertNotNull($coordinator->fresh());

        $this->as('admin')->gql(self::UPSERT, ['input' => ['name' => 'X1', 'description' => str_repeat('x', 301), 'defaultModel' => 'gpt']])
            ->assertGraphQLValidationKeys(['input.description', 'input.defaultModel']);
        $this->as('admin')->gql('mutation ($id: ID!) { deleteAgentTemplate(id: $id) { id } }', ['id' => 999999])
            ->assertJsonPath('data.deleteAgentTemplate', null);
    }

    public function test_shared_rules_start_with_the_shipped_text_and_keep_who_changed_them(): void
    {
        $locale = ShippedAgentTemplates::installationLocale();

        $this->as('admin')->gql('{ agentSharedRules { instructions startPrompt updatedAt updatedBy { id } } }')
            ->assertJsonPath('data.agentSharedRules.startPrompt', __('agents.shared_rules.start_prompt', [], $locale))
            ->assertJsonPath('data.agentSharedRules.updatedAt', null)
            ->assertJsonPath('data.agentSharedRules.instructions.type', 'doc');

        $this->as('admin')->gql('mutation ($doc: RichText) { updateAgentSharedRules(input: {instructions: $doc, startPrompt: "{name}, los."}) { instructions startPrompt updatedBy { id } updatedAt } }', ['doc' => $this->doc('Nur über den Planer.')])
            ->assertJsonPath('data.agentSharedRules', null)
            ->assertJsonPath('data.updateAgentSharedRules.instructions', $this->doc('Nur über den Planer.'))
            ->assertJsonPath('data.updateAgentSharedRules.startPrompt', '{name}, los.')
            ->assertJsonPath('data.updateAgentSharedRules.updatedBy.id', (string) $this->users['admin']->id);

        // Only the opening line: the rules stay.
        $this->as('admin')->gql('mutation { updateAgentSharedRules(input: {startPrompt: ""}) { instructions startPrompt } }')
            ->assertJsonPath('data.updateAgentSharedRules.instructions', $this->doc('Nur über den Planer.'))
            ->assertJsonPath('data.updateAgentSharedRules.startPrompt', __('agents.shared_rules.start_prompt', [], $locale));
    }

    public function test_the_models_come_from_the_configuration(): void
    {
        $this->as('admin')->gql('{ agentModels }')->assertJsonPath('data.agentModels', ['sonnet', 'opus', 'haiku']);
    }
}
