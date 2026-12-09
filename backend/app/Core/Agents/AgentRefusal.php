<?php

namespace App\Core\Agents;

use GraphQL\Error\ClientAware;
use GraphQL\Error\ProvidesExtensions;
use RuntimeException;

/**
 * A change to agents that is not possible (Auftrag 76 C). extensions.code says which; the message is the sentence in the
 * language of the request. Nothing was changed.
 */
final class AgentRefusal extends RuntimeException implements ClientAware, ProvidesExtensions
{
    /** The account is a person, not an agent. */
    public const NOT_AN_AGENT = 'NOT_AN_AGENT';

    /** The agent is deactivated (no new access while it is). */
    public const AGENT_DEACTIVATED = 'AGENT_DEACTIVATED';

    /** A built-in template is not deleted, only reset. */
    public const TEMPLATE_BUILTIN = 'TEMPLATE_BUILTIN';

    /** Only a built-in template is reset. */
    public const TEMPLATE_NOT_BUILTIN = 'TEMPLATE_NOT_BUILTIN';

    public function __construct(public readonly string $reason, public readonly string $name = '')
    {
        parent::__construct(__('agents.refusal.'.$reason, ['name' => $name]));
    }

    public function isClientSafe(): bool
    {
        return true;
    }

    public function getCategory(): string
    {
        return 'agents';
    }

    /**
     * @return array<string, string|bool>
     */
    public function getExtensions(): array
    {
        return ['code' => $this->reason, 'refusal' => true];
    }
}
