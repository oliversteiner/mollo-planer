<?php

namespace App\Services;

use App\Models\Idea;
use App\Models\User;
use Illuminate\Support\Facades\Log;

/**
 * Auftrag 90: every change of an idea is written to the log with the channel (ui or mcp), the account and the fields
 * that changed. The values themselves are not logged (an idea can hold private text). A protocol in the database
 * follows with Auftrag 53.
 */
class IdeaChangeLog
{
    /** The channel of the request: the MCP server, or else the web interface. */
    public static function channel(): string
    {
        return request()->is('mcp', 'mcp/*') ? 'mcp' : 'ui';
    }

    /**
     * @param  list<string>  $fields
     */
    public static function record(Idea $idea, User $actor, array $fields): void
    {
        if ($fields === []) {
            return;
        }

        Log::info('idea.updated', [
            'idea_id' => $idea->getKey(),
            'user_id' => $actor->getKey(),
            'channel' => self::channel(),
            'fields' => $fields,
        ]);
    }
}
