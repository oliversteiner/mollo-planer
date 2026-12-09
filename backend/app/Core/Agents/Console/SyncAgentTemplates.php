<?php

namespace App\Core\Agents\Console;

use App\Core\Agents\ShippedAgentTemplates;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Writes the missing built-in templates of agents (Auftrag 76 A). Safe at every installation and deployment: a template
 * that exists, changed or not, stays as it is.
 */
#[Signature('agents:sync-templates')]
#[Description('Create the missing built-in agent templates (coordinator, coder, ux, docs); changes nothing that exists')]
class SyncAgentTemplates extends Command
{
    public function handle(): int
    {
        $created = ShippedAgentTemplates::sync();

        $this->info($created === [] ? 'Agent templates: nothing missing.' : 'Agent templates created: '.implode(', ', $created));

        return self::SUCCESS;
    }
}
