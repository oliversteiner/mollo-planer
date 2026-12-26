<?php

namespace App\Core\Agents;

use App\Core\Rights\RightsScope;
use Closure;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

/**
 * The areas agents work in (Auftrag 125, K2c). The app implements it and binds it in its service provider; in the
 * planner an area is a project. Who may give or take an area is decided before join() and leave() through the rights of
 * the area (RightsScope); they keep the rules of the app on memberships.
 */
interface AgentAreas
{
    /**
     * The areas with these ids; an id without an area is left out.
     *
     * @param  list<string>  $ids
     * @return list<RightsScope>
     */
    public function find(array $ids): array;

    /**
     * Takes the agent into the area with the role for agents. Call inside a transaction.
     */
    public function join(Authenticatable $actor, RightsScope $area, Authenticatable $agent): void;

    /**
     * Takes the agent out of the area. Call inside a transaction.
     */
    public function leave(Authenticatable $actor, RightsScope $area, Authenticatable $agent): void;

    /**
     * What to eager load on agent accounts so that of() and summaries() cost no further query: only the areas the
     * viewer may see.
     *
     * @return array<string, Closure>
     */
    public function visibleTo(Authenticatable $viewer): array;

    /**
     * The loaded areas of an agent, by name.
     *
     * @return Collection<int, covariant Model>
     */
    public function of(Authenticatable $agent): Collection;

    /**
     * The same as id and name (launch configuration).
     *
     * @return list<array{id: string, name: string}>
     */
    public function summaries(Authenticatable $agent): array;
}
