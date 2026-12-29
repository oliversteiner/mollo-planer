<?php

namespace App\Core\Activity;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;

/** The account behind an entry: only its id and kind, never its name. */
final readonly class ActivityActor
{
    private function __construct(public ?int $id, public ActorKind $kind) {}

    public static function of(?Authenticatable $account): self
    {
        if ($account === null) {
            return new self(null, ActorKind::SYSTEM);
        }

        $isAgent = $account instanceof Model && (bool) $account->getAttribute('is_agent');

        return new self((int) $account->getAuthIdentifier(), $isAgent ? ActorKind::AGENT : ActorKind::USER);
    }
}
