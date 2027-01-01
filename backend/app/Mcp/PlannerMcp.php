<?php

namespace App\Mcp;

use App\Core\Mcp\McpRegistry;
use App\Models\User;
use App\Tools\AddComment;
use App\Tools\CreateAgentToken;
use App\Tools\CreateDocument;
use App\Tools\CreateIdea;
use App\Tools\ExportPlan;
use App\Tools\GetAgentLaunchConfig;
use App\Tools\GetDocument;
use App\Tools\GetIdea;
use App\Tools\GetProjectAiContext;
use App\Tools\GetProjectStatistics;
use App\Tools\ImportPlan;
use App\Tools\ListComments;
use App\Tools\ListDocuments;
use App\Tools\ListIdeas;
use App\Tools\ListProjects;
use App\Tools\ListTasks;
use App\Tools\ListTemplates;
use App\Tools\ListUsers;
use App\Tools\Reorder;
use App\Tools\RevokeAgentToken;
use App\Tools\Search;
use App\Tools\Tool;
use App\Tools\UpdateDocument;
use App\Tools\UpdateIdea;
use App\Tools\UpdateTasks;
use App\Tools\WhoAmI;
use Illuminate\Contracts\Auth\Authenticatable;

/**
 * Registers the MCP server of the planner with the base (Auftrag 154 A): its name, its instructions and its tools.
 * Bound in AppServiceProvider. A new tool is written in App\Tools and entered here, nowhere else.
 */
final class PlannerMcp
{
    /** @var list<class-string<Tool>> */
    public const TOOLS = [
        WhoAmI::class,
        ListProjects::class,
        ListTemplates::class,
        ListUsers::class,
        ExportPlan::class,
        ListTasks::class,
        ImportPlan::class,
        UpdateTasks::class,
        Reorder::class,
        AddComment::class,
        ListComments::class,
        Search::class,
        CreateIdea::class,
        ListIdeas::class,
        GetIdea::class,
        UpdateIdea::class,
        ListDocuments::class,
        GetDocument::class,
        CreateDocument::class,
        UpdateDocument::class,
        GetProjectAiContext::class,
        GetProjectStatistics::class,
        GetAgentLaunchConfig::class,
        CreateAgentToken::class,
        RevokeAgentToken::class,
    ];

    public static function registry(): McpRegistry
    {
        return new McpRegistry(
            name: 'mollo-planer',
            version: '2.0.0',
            instructions: fn (?Authenticatable $user): string => PlannerInstructions::for($user instanceof User ? $user : null),
            tools: self::TOOLS,
        );
    }
}
