<?php

namespace App\Core\Agents;

use App\Core\Rights\CoreRight;
use App\Models\User;
use App\Support\Rights;

/**
 * Agents, their templates and shared rules, the launch configuration (Auftrag 76 B): the right agents.manage. It does not
 * need users.manage. An agent account never has it (Rights::neverForAgents).
 */
class AgentPolicy
{
    public function manage(User $user): bool
    {
        return Rights::allows($user, CoreRight::AGENTS_MANAGE);
    }
}
