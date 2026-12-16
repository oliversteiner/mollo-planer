<?php

namespace App\Console\Commands;

use App\Console\Concerns\ManagesUserAccounts;
use App\GraphQL\Errors\MembershipRefusal;
use App\Models\Project;
use App\Models\Role;
use App\Models\User;
use App\Services\ProjectMembership;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

use function Laravel\Prompts\select;

/**
 * Shows the members of a project, adds a person or changes their project role, or removes them (--remove). The rules
 * are the ones of setProjectMember and removeProjectMember (ProjectMembership): valid project roles, the last person
 * who may delete the project stays, an agent account only as Agent, a person never. Nobody is acting here, so the
 * right to manage members is not asked; whoever has a shell on the server may do what an owner may. The arguments
 * are the decision: no question is asked when they are all given, so it works with --no-interaction too.
 */
#[Signature('app:project-member
    {project : Id or exact name of the project}
    {user? : E-mail address or id of the person (without it the members are listed)}
    {role? : Key of a project role (without it you choose)}
    {--remove : Take the person out of the project}')]
#[Description('List the members of a project, add a person or change the role, or remove them (--remove)')]
class ProjectMember extends Command
{
    use ManagesUserAccounts;

    public function handle(ProjectMembership $membership): int
    {
        $project = $this->projectOrFail();

        if ($project === null) {
            return self::FAILURE;
        }

        if ($this->argument('user') === null) {
            $this->listMembers($project);

            return self::SUCCESS;
        }

        $user = $this->userOrFail();

        if ($user === null) {
            return self::FAILURE;
        }

        return $this->option('remove')
            ? $this->remove($membership, $project, $user)
            : $this->set($membership, $project, $user);
    }

    private function set(ProjectMembership $membership, Project $project, User $user): int
    {
        $role = $this->chooseRole($project, $user);

        if ($role === null) {
            return self::FAILURE;
        }

        $old = $project->roleOf($user);

        try {
            DB::transaction(fn () => $membership->set(null, $project, $user, $role));
        } catch (ValidationException|MembershipRefusal $exception) {
            return $this->refused($exception);
        }

        $this->logIntervention($user, 'project-member-set', ['project_id' => $project->getKey(), 'from' => $old?->key, 'to' => $role->key]);
        $this->components->info(__('console.project_member.set', ['name' => $user->name, 'project' => $project->name, 'role' => $role->key]));

        return self::SUCCESS;
    }

    private function remove(ProjectMembership $membership, Project $project, User $user): int
    {
        if ($project->roleOf($user) === null) {
            $this->components->info(__('console.project_member.not_a_member', ['name' => $user->name, 'project' => $project->name]));

            return self::SUCCESS;
        }

        try {
            DB::transaction(fn () => $membership->remove(null, $project, $user));
        } catch (ValidationException|MembershipRefusal $exception) {
            return $this->refused($exception);
        }

        $this->logIntervention($user, 'project-member-remove', ['project_id' => $project->getKey()]);
        $this->components->info(__('console.project_member.removed', ['name' => $user->name, 'project' => $project->name]));

        return self::SUCCESS;
    }

    private function refused(ValidationException|MembershipRefusal $exception): int
    {
        $messages = $exception instanceof ValidationException ? collect($exception->errors())->flatten()->all() : [$exception->getMessage()];

        foreach ($messages as $message) {
            $this->components->error((string) $message);
        }

        return self::FAILURE;
    }

    /** The project of the argument: by id, or by the exact name (any case). Several with the name: none, with a list. */
    private function projectOrFail(): ?Project
    {
        $needle = trim((string) $this->argument('project'));

        if (ctype_digit($needle)) {
            $project = Project::query()->find((int) $needle);
        } else {
            /** @var Collection<int, Project> $found */
            $found = Project::query()->whereRaw('LOWER(name) = ?', [mb_strtolower($needle)])->orderBy('id')->get();

            if ($found->count() > 1) {
                $this->components->error(__('console.project_member.ambiguous', ['project' => $needle]));
                $this->table([__('console.project_member.id'), __('console.project_member.name')], $found->map(fn (Project $project): array => [$project->getKey(), $project->name])->all());

                return null;
            }

            $project = $found->first();
        }

        if ($project === null) {
            $this->components->error(__('console.project_member.not_found', ['project' => $needle]));
        }

        return $project;
    }

    private function chooseRole(Project $project, User $user): ?Role
    {
        $roles = collect(Role::ofScope(Role::SCOPE_PROJECT))->keyBy('key');
        $typed = $this->argument('role');

        if ($typed === null) {
            if (! $this->input->isInteractive()) {
                $this->components->error(__('console.project_member.needs_role', ['roles' => $roles->keys()->implode(', ')]));

                return null;
            }

            return $roles->get((string) select(
                label: __('console.project_member.choose', ['name' => $user->name, 'project' => $project->name]),
                options: $roles->keys()->all(),
                default: $project->roleOf($user)?->key,
            ));
        }

        $role = $roles->get(mb_strtolower(trim((string) $typed)));

        if ($role === null) {
            $this->components->error(__('console.project_member.unknown_role', ['role' => $typed, 'roles' => $roles->keys()->implode(', ')]));
        }

        return $role;
    }

    private function listMembers(Project $project): void
    {
        $members = $project->members()->orderBy('name')->orderBy('users.id')->get();

        $this->components->info(__('console.project_member.members', ['project' => $project->name, 'count' => $members->count()]));
        $this->table(
            [__('console.project_member.id'), __('console.project_member.name'), __('console.project_member.email'), __('console.project_member.role')],
            $members->map(fn (User $member): array => [$member->getKey(), $member->name, $member->email, $project->roleOf($member)->key ?? '-'])->all(),
        );
    }
}
