<?php

namespace App\GraphQL\Errors;

use GraphQL\Error\ClientAware;
use GraphQL\Error\ProvidesExtensions;
use RuntimeException;

/**
 * An account that cannot be deactivated or reactivated this way (Auftrag 111). extensions.code says why; the message is
 * the sentence in the language of the request. Nothing was changed.
 */
final class AccountRefusal extends RuntimeException implements ClientAware, ProvidesExtensions
{
    /** An agent account: it has its own way (deactivateAgent). */
    public const AGENT_ACCOUNT = 'AGENT_ACCOUNT';

    /** Nobody locks themselves out. */
    public const OWN_ACCOUNT = 'OWN_ACCOUNT';

    /** The last active person with users.manage or roles.manage. */
    public const LAST_ADMIN = 'LAST_ADMIN';

    public function __construct(public readonly string $reason, public readonly string $name = '')
    {
        parent::__construct(__('users.refusal.'.$reason, ['name' => $name]));
    }

    public function isClientSafe(): bool
    {
        return true;
    }

    public function getCategory(): string
    {
        return 'account';
    }

    /**
     * @return array<string, string|bool>
     */
    public function getExtensions(): array
    {
        return ['code' => $this->reason, 'refusal' => true];
    }
}
