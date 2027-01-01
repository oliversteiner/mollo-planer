<?php

namespace Tests\Fixtures;

use App\Core\Rights\RegisteredRight;
use App\Core\Rights\RightsScope;
use Illuminate\Contracts\Auth\Authenticatable;

/** An area that is not a project and not a model (Auftrag 125): the members are a plain list of user id => role id. */
final class FakeArea implements RightsScope
{
    /**
     * @param  array<int, int>  $roleIds
     */
    public function __construct(
        private readonly array $roleIds = [],
        private readonly bool $archived = false,
        private readonly string $kind = RegisteredRight::SCOPE_PROJECT,
    ) {}

    public function rightsKind(): string
    {
        return $this->kind;
    }

    public function getKey(): int
    {
        return 1;
    }

    public function roleIdOf(Authenticatable $user): ?int
    {
        return $this->roleIds[$user->getAuthIdentifier()] ?? null;
    }

    public function isArchived(): bool
    {
        return $this->archived;
    }
}
