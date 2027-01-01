<?php

namespace App\Tools;

use App\Core\Mcp\McpRegistry;
use InvalidArgumentException;

/**
 * Every tool, in one place (task 34). Both adapters read this list (the MCP server and the Claude tool use of the
 * assistant). The app registers its tools with App\Core\Mcp\McpRegistry; the planner does it in App\Mcp\PlannerMcp.
 */
final class ToolRegistry
{
    /**
     * @return list<Tool>
     */
    public static function all(): array
    {
        return app(McpRegistry::class)->all();
    }

    public static function find(string $name): ?Tool
    {
        return app(McpRegistry::class)->find($name);
    }

    /**
     * @throws InvalidArgumentException when no tool has this name
     */
    public static function get(string $name): Tool
    {
        return app(McpRegistry::class)->get($name);
    }
}
