<?php

namespace App\Mcp;

use App\Core\Mcp\McpRegistry;
use App\Models\User;

/**
 * The instructions the server sends with `initialize`: the text the app registered (App\Core\Mcp\McpRegistry).
 */
final class ServerInstructions
{
    public static function for(?User $user): string
    {
        return app(McpRegistry::class)->instructionsFor($user);
    }
}
