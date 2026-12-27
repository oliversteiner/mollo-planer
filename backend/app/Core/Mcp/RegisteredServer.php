<?php

namespace App\Core\Mcp;

use App\Mcp\ToolAdapter;
use App\Tools\Tool;
use Illuminate\Contracts\Auth\Authenticatable;
use Laravel\Mcp\Server;
use Laravel\Mcp\Server\Contracts\Transport;
use Laravel\Mcp\Server\ServerContext;

/**
 * The MCP server of an app: name, version, instructions and tools come from McpRegistry, nothing is fixed here
 * (Auftrag 154 A). It acts as the owner of the token with their exact permissions.
 */
class RegisteredServer extends Server
{
    /**
     * Filled from the registry: the tools are described once (App\Tools), this server only offers them.
     *
     * @var array<int, Server\Tool>
     */
    protected array $tools = [];

    /**
     * Every tool in one page of tools/list: with 16 tools the default of 15 would hide one behind a cursor that not every
     * client follows (Auftrag 76 E).
     */
    public int $defaultPaginationLength = 50;

    protected array $resources = [];

    protected array $prompts = [];

    public function __construct(Transport $transport, private readonly McpRegistry $registry)
    {
        parent::__construct($transport);

        $this->name = $registry->name;
        $this->version = $registry->version;
        $this->tools = array_map(fn (Tool $tool): ToolAdapter => new ToolAdapter($tool), $registry->all());
    }

    /**
     * The instructions are made per request: they may name the account of the token.
     */
    public function createContext(): ServerContext
    {
        $user = request()->user();
        $this->instructions = $this->registry->instructionsFor($user instanceof Authenticatable ? $user : null);

        return parent::createContext();
    }
}
