<?php

namespace App\Core\Agents;

use App\Core\Agents\Console\SyncAgentTemplates;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

/** Agents with a persona (Auftrag 76): the policy of the right agents.manage and the command for the built-in templates. */
class AgentsServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Gate::policy(AgentTemplate::class, AgentPolicy::class);

        if ($this->app->runningInConsole()) {
            $this->commands([SyncAgentTemplates::class]);
        }
    }
}
