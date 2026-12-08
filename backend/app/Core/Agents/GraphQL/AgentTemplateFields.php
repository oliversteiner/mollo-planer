<?php

namespace App\Core\Agents\GraphQL;

use App\Core\Agents\AgentTemplate;
use App\Core\Agents\ShippedAgentTemplates;

/** Fields of AgentTemplate that are worked out (agentCount comes with the list as withCount). */
class AgentTemplateFields
{
    public function isModified(AgentTemplate $template): bool
    {
        return ShippedAgentTemplates::isModified($template);
    }

    public function agentCount(AgentTemplate $template): int
    {
        return (int) ($template->profiles_count ?? $template->profiles()->count());
    }
}
