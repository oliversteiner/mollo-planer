<?php

namespace App\Mcp\Servers;

use App\Core\Mcp\RegisteredServer;

/**
 * MCP server of the planner (POST /mcp, routes/ai.php): lets AI clients read a project as a planer-v2 document
 * (export_plan) and write changes back (import_plan / update_tasks), acting as the owner of the token with their exact
 * permissions. What it says and offers is registered in App\Mcp\PlannerMcp.
 */
final class MolloPlanerServer extends RegisteredServer {}
