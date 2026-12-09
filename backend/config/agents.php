<?php

/*
 * Agents (Auftrag 76, docs/ux-agenten.md). The models an agent can start with and the tools that start it are lists,
 * never free input. A model is the short name the tool understands (claude --model opus). Only Claude Code is built;
 * the field stays so that other tools can follow (adapters of the CLI, Auftrag 79).
 */
return [
    'models' => ['sonnet', 'opus', 'haiku'],

    'tools' => ['claude_code'],

    /*
     * The built-in templates, in their order. Name, role, description and instructions are in lang/{de,en}/agents.php
     * (agents.templates.shipped.<key>); written into the database by agents:sync-templates in the standard language.
     */
    'templates' => [
        'coordinator' => ['default_model' => 'opus'],
        'coder' => ['default_model' => 'sonnet'],
        'ux' => ['default_model' => 'opus'],
        'docs' => ['default_model' => 'sonnet'],
    ],
];
