<?php

namespace App\Services;

use App\Core\Agents\AgentAreas;
use App\Core\Rights\RightsScope;
use App\Models\Project;
use App\Models\User;
use App\Support\Rights;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\Relation;
use InvalidArgumentException;

/**
 * The areas of agents in the planner are its projects (Auftrag 125, K2c). Memberships go through ProjectMembership,
 * with the project role Agent.
 */
class ProjectAgentAreas implements AgentAreas
{
    public function __construct(private readonly ProjectMembership $membership) {}

    public function find(array $ids): array
    {
        return Project::query()->whereKey($ids)->get()->all();
    }

    public function join(Authenticatable $actor, RightsScope $area, Authenticatable $agent): void
    {
        $role = ProjectMembership::agentRole() ?? throw new \RuntimeException('The project role Agent is missing.');

        $this->membership->set($this->user($actor), $this->project($area), $this->user($agent), $role);
    }

    public function leave(Authenticatable $actor, RightsScope $area, Authenticatable $agent): void
    {
        $this->membership->remove($this->user($actor), $this->project($area), $this->user($agent));
    }

    public function visibleTo(Authenticatable $viewer): array
    {
        $viewer = $this->user($viewer);

        return [
            'projects' => fn (Relation $projects) => $projects
                ->where(fn (Builder $visible) => Rights::constrainToVisibleProjects($visible, $viewer))
                ->orderBy('projects.name'),
        ];
    }

    public function of(Authenticatable $agent): Collection
    {
        return $this->user($agent)->projects;
    }

    public function summaries(Authenticatable $agent): array
    {
        return $this->user($agent)->projects
            ->map(fn (Project $project): array => ['id' => (string) $project->getKey(), 'name' => $project->name])
            ->values()
            ->all();
    }

    private function project(RightsScope $area): Project
    {
        return $area instanceof Project ? $area : throw new InvalidArgumentException('The area is not a project.');
    }

    private function user(Authenticatable $account): User
    {
        return $account instanceof User ? $account : throw new InvalidArgumentException('The account is not a user.');
    }
}
