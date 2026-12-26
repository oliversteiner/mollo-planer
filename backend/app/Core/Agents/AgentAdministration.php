<?php

namespace App\Core\Agents;

use App\Core\Accounts\AgentAccounts;
use App\Core\Rights\CoreRight;
use App\Models\Project;
use App\Models\User;
use App\Services\AgentAccess;
use App\Services\ProjectMembership;
use App\Support\McpTokens;
use App\Support\Rights;
use GraphQL\Error\ClientAware;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\NewAccessToken;
use Throwable;

/**
 * Agents with a persona (Auftrag 76 C, docs/ux-agenten.md 7 and 11): create one from a template, change its persona,
 * give and take its projects, deactivate and reactivate it. The right agents.manage is checked by the schema (@can); here
 * the rules on top: projects only where the acting person may manage members (ProjectMembership, like setProjectMember),
 * other memberships of the agent stay untouched.
 */
class AgentAdministration
{
    public function __construct(
        private readonly AgentAccounts $accounts,
        private readonly ProjectMembership $membership,
        private readonly AgentAccess $access,
    ) {}

    /**
     * Account (identifier as in Auftrag 58), profile as a COPY of the template and the memberships with the role Agent:
     * one transaction, all or nothing. A token is made only on request (normally the launch command makes it).
     *
     * @param  array{templateId?: int|string|null, name: string, roleLabel?: string|null, defaultModel?: string|null, projectIds?: list<int|string>|null, createToken?: bool|null, tokenName?: string|null}  $input
     * @return array{agent: User, token: NewAccessToken|null}
     *
     * @throws AuthorizationException a project in which the person may not manage members
     * @throws ValidationException
     */
    public function create(User $actor, array $input): array
    {
        $template = isset($input['templateId']) ? AgentTemplate::query()->find($input['templateId']) : null;

        if (isset($input['templateId']) && $template === null) {
            throw ValidationException::withMessages(['input.templateId' => __('validation.exists', ['attribute' => 'templateId'])]);
        }

        $projects = $this->projects($input['projectIds'] ?? []);

        return DB::transaction(function () use ($actor, $input, $template, $projects): array {
            $agent = $this->accounts->create($input['name'], null, $actor);

            $profile = new AgentProfile([
                'role_label' => self::blankToNull($input['roleLabel'] ?? null) ?? $template?->role_label,
                'instructions' => $template?->instructions,
                'default_model' => self::blankToNull($input['defaultModel'] ?? null) ?? $template->default_model ?? ShippedAgentTemplates::defaultModel(),
                'tool' => $template->tool ?? ShippedAgentTemplates::DEFAULT_TOOL,
            ]);
            $profile->forceFill([
                'user_id' => $agent->getKey(),
                'template_id' => $template?->getKey(),
                'template_copied_at' => $template === null ? null : now(),
            ])->save();

            $role = ProjectMembership::agentRole() ?? throw new \RuntimeException('The project role Agent is missing.');

            foreach ($projects as $project) {
                $this->membership->set($actor, $project, $agent, $role);
            }

            $token = ($input['createToken'] ?? false)
                ? $this->access->create($actor, $agent, self::blankToNull($input['tokenName'] ?? null) ?? self::tokenName($agent->name))
                : null;

            return ['agent' => $agent->setRelation('agentProfile', $profile), 'token' => $token];
        });
    }

    /**
     * Changes the persona; an agent without one (made before Auftrag 76) gets one. A template given here only records
     * where the text came from ("Übernehmen", docs/ux-agenten.md 7.2); the fields themselves come from the input.
     *
     * @param  array{name?: string|null, roleLabel?: string|null, instructions?: array<string, mixed>|null, defaultModel?: string|null, startPrompt?: string|null, templateId?: int|string|null}  $input
     */
    public function updateProfile(User $agent, array $input): User
    {
        self::ensureAgent($agent);

        return DB::transaction(function () use ($agent, $input): User {
            if (array_key_exists('name', $input) && $input['name'] !== null) {
                $agent->forceFill(['name' => trim($input['name'])])->save();
            }

            $profile = $agent->agentProfile ?? (new AgentProfile([
                'default_model' => ShippedAgentTemplates::defaultModel(),
                'tool' => ShippedAgentTemplates::DEFAULT_TOOL,
            ]))->forceFill(['user_id' => $agent->getKey()]);

            foreach (['roleLabel' => 'role_label', 'startPrompt' => 'start_prompt'] as $field => $column) {
                if (array_key_exists($field, $input)) {
                    $profile->{$column} = self::blankToNull($input[$field]);
                }
            }

            if (array_key_exists('instructions', $input)) {
                $profile->instructions = AgentInstructions::normalize($input['instructions']);
            }

            if (($input['defaultModel'] ?? null) !== null) {
                $profile->default_model = $input['defaultModel'];
            }

            if (array_key_exists('templateId', $input) && $input['templateId'] !== null) {
                $template = AgentTemplate::query()->find($input['templateId'])
                    ?? throw ValidationException::withMessages(['input.templateId' => __('validation.exists', ['attribute' => 'templateId'])]);
                $profile->forceFill(['template_id' => $template->getKey(), 'template_copied_at' => now()]);
            }

            $profile->save();

            return $agent->setRelation('agentProfile', $profile->load('template'));
        });
    }

    /**
     * Adds and removes projects one by one, each in its own transaction: a refused change leaves the others done
     * (docs/ux-agenten.md 7.3). The answer names the outcome per project; a refusal says why with a code.
     *
     * @param  list<int|string>  $add
     * @param  list<int|string>  $remove
     * @return list<array{projectId: string, action: string, ok: bool, code: string|null, message: string|null}>
     */
    public function setProjects(User $actor, User $agent, array $add, array $remove): array
    {
        self::ensureAgent($agent);
        $results = [];

        foreach ([['ADD', $add], ['REMOVE', $remove]] as [$action, $ids]) {
            foreach (array_values(array_unique(array_map('strval', $ids))) as $id) {
                $results[] = ['projectId' => $id, 'action' => $action] + $this->changeProject($actor, $agent, $id, $action);
            }
        }

        return $results;
    }

    /**
     * Revokes every access, locks the account; the memberships stay (history). The acting person confirmed the password.
     */
    public function deactivate(User $actor, User $agent): User
    {
        self::ensureAgent($agent);

        return DB::transaction(function () use ($actor, $agent): User {
            $revoked = McpTokens::revokeAll($agent);
            $agent->forceFill(['deactivated_at' => $agent->deactivated_at ?? now()])->save();

            DB::afterCommit(fn () => Log::warning('Agent deactivated.', [
                'admin_id' => $actor->getKey(),
                'agent_id' => $agent->getKey(),
                'revoked_accesses' => $revoked,
            ]));

            return $agent;
        });
    }

    /** The account gets in again; its accesses stay revoked, a new one is made with the launch command or on its page. */
    public function reactivate(User $actor, User $agent): User
    {
        self::ensureAgent($agent);

        $agent->forceFill(['deactivated_at' => null])->save();
        Log::warning('Agent reactivated.', ['admin_id' => $actor->getKey(), 'agent_id' => $agent->getKey()]);

        return $agent;
    }

    /**
     * @throws AgentRefusal
     */
    public static function ensureAgent(User $user): void
    {
        if (! $user->isAgent()) {
            throw new AgentRefusal(AgentRefusal::NOT_AN_AGENT, (string) $user->name);
        }
    }

    /**
     * The suggested name of an access made together with the agent: the environment variable it goes into, as the
     * dialog of the accesses suggests it (frontend utils/agent-access.ts, defaultAccessName).
     */
    public static function tokenName(string $agentName): string
    {
        $part = strtr($agentName, ['ä' => 'AE', 'ö' => 'OE', 'ü' => 'UE', 'Ä' => 'AE', 'Ö' => 'OE', 'Ü' => 'UE']);
        $part = trim((string) preg_replace('/[^A-Z0-9]+/', '_', mb_strtoupper($part)), '_');
        $part = mb_substr($part === '' ? 'AGENT' : $part, 0, 60 - mb_strlen('MOLLOPLANER__TOKEN'));

        return 'MOLLOPLANER_'.$part.'_TOKEN';
    }

    /**
     * @param  list<int|string>  $ids
     * @return list<Project>
     *
     * @throws ValidationException
     */
    private function projects(array $ids): array
    {
        $ids = array_values(array_unique(array_map('strval', $ids)));
        $projects = Project::query()->whereKey($ids)->get();

        if ($projects->count() !== count($ids)) {
            throw ValidationException::withMessages(['input.projectIds' => __('agents.project_result.NOT_FOUND')]);
        }

        return $projects->all();
    }

    /**
     * @return array{ok: bool, code: string|null, message: string|null}
     */
    private function changeProject(User $actor, User $agent, string $id, string $action): array
    {
        $project = Project::query()->find($id);

        if ($project === null) {
            return self::refused('NOT_FOUND');
        }

        if ($project->isArchived() && Rights::canView($actor, $project)) {
            return self::refused('ARCHIVED');
        }

        if (! Rights::allows($actor, CoreRight::MEMBERS_MANAGE, $project)) {
            // Also for a project the person cannot see: the same answer as for one that does not exist would tell more.
            return self::refused(Rights::canView($actor, $project) ? 'NOT_ALLOWED' : 'NOT_FOUND');
        }

        try {
            DB::transaction(function () use ($actor, $agent, $project, $action): void {
                if ($action === 'ADD') {
                    $role = ProjectMembership::agentRole() ?? throw new \RuntimeException('The project role Agent is missing.');
                    $this->membership->set($actor, $project, $agent, $role);
                } else {
                    $this->membership->remove($actor, $project, $agent);
                }
            });
        } catch (AuthorizationException) {
            return self::refused('NOT_ALLOWED');
        } catch (ValidationException $error) {
            return ['ok' => false, 'code' => 'REFUSED', 'message' => (string) collect($error->errors())->flatten()->first()];
        } catch (Throwable $error) {
            if ($error instanceof ClientAware && $error->isClientSafe()) {
                return ['ok' => false, 'code' => 'REFUSED', 'message' => $error->getMessage()];
            }

            throw $error;
        }

        return ['ok' => true, 'code' => null, 'message' => null];
    }

    /**
     * @return array{ok: bool, code: string, message: string}
     */
    private static function refused(string $code): array
    {
        return ['ok' => false, 'code' => $code, 'message' => (string) __('agents.project_result.'.$code)];
    }

    private static function blankToNull(?string $value): ?string
    {
        $value = $value === null ? null : trim($value);

        return $value === '' ? null : $value;
    }
}
