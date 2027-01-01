<?php

/*
 * Types of the planner that the schema files of the base name today (Auftrag 156, docs/kit-landkarte.md). The list can
 * only shrink: tests/Architecture/SchemaBoundaryTest.php fails on a new one and on an entry that is no longer needed.
 */

return [
    'core/agents.graphql -> RichText' => 'K6 · the text of an agent as a service of the base (Core\Agents\AgentInstructions)',
];
