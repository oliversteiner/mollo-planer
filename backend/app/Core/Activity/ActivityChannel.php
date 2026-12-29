<?php

namespace App\Core\Activity;

/** Through which entrance a change came in (docs/protokoll.md §4). */
enum ActivityChannel: string
{
    case WEB = 'web';
    case MCP = 'mcp';
    case ASSISTANT = 'assistant';
    case CONSOLE = 'console';
    /** The scheduler and the queue worker it starts. */
    case SYSTEM = 'system';
}
