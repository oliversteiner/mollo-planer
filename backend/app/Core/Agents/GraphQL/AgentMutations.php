<?php

namespace App\Core\Agents\GraphQL;

use App\Core\Agents\AgentAdministration;
use App\Core\Agents\AgentDirectory;
use App\Core\Agents\AgentInstructions;
use App\Core\Agents\AgentRefusal;
use App\Core\Agents\AgentSharedRules;
use App\Core\Agents\AgentTemplate;
use App\Core\Agents\ShippedAgentTemplates;
use App\GraphQL\Concerns\ConfirmsPassword;
use App\GraphQL\Concerns\ResolvesViewer;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Nuwave\Lighthouse\Support\Contracts\GraphQLContext;

/**
 * Changing agents, templates and shared rules (Auftrag 76 C, D). The right is checked by the schema (@can); creating an
 * agent and deactivating one also need a recent password confirmation, as making an access does.
 */
class AgentMutations
{
    use ConfirmsPassword;
    use ResolvesViewer;

    public function __construct(private readonly AgentAdministration $agents) {}

    /**
     * @param  array{input: array<string, mixed>}  $args
     */
    public function create(mixed $root, array $args, GraphQLContext $context): User
    {
        $viewer = $this->viewer($context);
        $this->requireRecentPasswordConfirmation();

        ['agent' => $agent, 'token' => $token] = $this->agents->create($viewer, $args['input']);

        if ($token !== null) {
            $agent->setAttribute(AgentFields::NEW_TOKEN, ['token' => $token->accessToken, 'plainTextToken' => $token->plainTextToken]);
        }

        return $agent;
    }

    /**
     * @param  array{agentId: int|string, input: array<string, mixed>}  $args
     */
    public function updateProfile(mixed $root, array $args, GraphQLContext $context): User
    {
        $viewer = $this->viewer($context);
        $this->agents->updateProfile(User::findOrFail($args['agentId']), $args['input']);

        return $this->reload($viewer, $args['agentId']);
    }

    /**
     * @param  array{agentId: int|string, add: list<int|string>, remove: list<int|string>}  $args
     * @return array{agent: User, results: list<array<string, mixed>>}
     */
    public function setProjects(mixed $root, array $args, GraphQLContext $context): array
    {
        $viewer = $this->viewer($context);
        $results = $this->agents->setProjects($viewer, User::findOrFail($args['agentId']), $args['add'], $args['remove']);

        return ['agent' => $this->reload($viewer, $args['agentId']), 'results' => $results];
    }

    /**
     * @param  array{agentId: int|string}  $args
     */
    public function deactivate(mixed $root, array $args, GraphQLContext $context): User
    {
        $viewer = $this->viewer($context);
        $this->requireRecentPasswordConfirmation();
        $this->agents->deactivate($viewer, User::findOrFail($args['agentId']));

        return $this->reload($viewer, $args['agentId']);
    }

    /**
     * @param  array{agentId: int|string}  $args
     */
    public function reactivate(mixed $root, array $args, GraphQLContext $context): User
    {
        $viewer = $this->viewer($context);
        $this->agents->reactivate($viewer, User::findOrFail($args['agentId']));

        return $this->reload($viewer, $args['agentId']);
    }

    /**
     * @param  array{id?: int|string|null, input: array<string, mixed>}  $args
     */
    public function upsertTemplate(mixed $root, array $args): AgentTemplate
    {
        $input = $args['input'];
        $template = isset($args['id']) ? AgentTemplate::query()->findOrFail($args['id']) : new AgentTemplate([
            'tool' => ShippedAgentTemplates::DEFAULT_TOOL,
            'sort' => (int) AgentTemplate::query()->max('sort') + 1,
        ]);
        $template->is_builtin ??= false;

        $template->fill([
            'name' => trim($input['name']),
            'role_label' => self::blankToNull($input['roleLabel'] ?? null),
            'description' => trim($input['description']),
            'instructions' => AgentInstructions::normalize($input['instructions'] ?? null),
            'default_model' => $input['defaultModel'],
        ])->save();

        return $template->loadCount('profiles');
    }

    /**
     * @param  array{id: int|string}  $args
     */
    public function deleteTemplate(mixed $root, array $args): ?AgentTemplate
    {
        $template = AgentTemplate::query()->find($args['id']);

        if ($template === null) {
            return null;
        }

        if ($template->is_builtin) {
            throw new AgentRefusal(AgentRefusal::TEMPLATE_BUILTIN);
        }

        // The agents keep their copy; their origin becomes "without template" (foreign key: set null).
        return DB::transaction(function () use ($template): AgentTemplate {
            $template->loadCount('profiles');
            $template->delete();

            return $template;
        });
    }

    /**
     * @param  array{id: int|string}  $args
     */
    public function resetTemplate(mixed $root, array $args): AgentTemplate
    {
        return ShippedAgentTemplates::reset(AgentTemplate::query()->findOrFail($args['id']))->loadCount('profiles');
    }

    /**
     * @param  array{input: array{instructions?: array<string, mixed>|null, startPrompt?: string|null}}  $args
     * @return array<string, mixed>
     */
    public function updateSharedRules(mixed $root, array $args, GraphQLContext $context): array
    {
        $current = AgentSharedRules::current();
        $input = $args['input'];

        AgentSharedRules::update(
            array_key_exists('instructions', $input) ? $input['instructions'] : $current['instructions'],
            array_key_exists('startPrompt', $input) ? $input['startPrompt'] : $current['startPrompt'],
            $this->viewer($context),
        );

        return AgentSharedRules::current();
    }

    private function reload(User $viewer, int|string $id): User
    {
        return AgentDirectory::find($viewer, $id) ?? throw new AgentRefusal(AgentRefusal::NOT_AN_AGENT, (string) User::query()->find($id)?->name);
    }

    private static function blankToNull(?string $value): ?string
    {
        $value = $value === null ? null : trim($value);

        return $value === '' ? null : $value;
    }
}
