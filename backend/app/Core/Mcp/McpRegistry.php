<?php

namespace App\Core\Mcp;

use App\Tools\Tool;
use Closure;
use Illuminate\Contracts\Auth\Authenticatable;
use InvalidArgumentException;

/**
 * What the app registers with the MCP framework (Auftrag 154 A): the name and version of its server, the text a session
 * starts with and its tools. One instance per application, bound by the app (like the rights, RightsCatalog). The
 * framework reads only this and knows no tool or text of the app.
 */
final readonly class McpRegistry
{
    /**
     * @param  Closure(?Authenticatable): string  $instructions  The text sent with `initialize`, for the account of the token
     * @param  list<class-string<Tool>>  $tools  In the order of tools/list
     */
    public function __construct(
        public string $name,
        public string $version,
        private Closure $instructions,
        public array $tools,
    ) {}

    public function instructionsFor(?Authenticatable $user): string
    {
        return ($this->instructions)($user);
    }

    /**
     * @return list<Tool>
     */
    public function all(): array
    {
        return array_map(fn (string $class): Tool => app($class), $this->tools);
    }

    public function find(string $name): ?Tool
    {
        foreach ($this->all() as $tool) {
            if ($tool->name() === $name) {
                return $tool;
            }
        }

        return null;
    }

    /**
     * @throws InvalidArgumentException when no tool has this name
     */
    public function get(string $name): Tool
    {
        return $this->find($name) ?? throw new InvalidArgumentException("Unknown tool [{$name}].");
    }
}
