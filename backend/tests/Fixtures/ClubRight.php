<?php

namespace Tests\Fixtures;

use App\Core\Rights\RegisteredRight;

/** The rights of an app that is not the planner (Auftrag 125, K2b): its areas are clubs. */
enum ClubRight: string implements RegisteredRight
{
    case CLUB_DELETE = 'club.delete';
    case CLUBS_VIEW_ALL = 'clubs.viewAll';
    case CLUBS_MANAGE_ANY = 'clubs.manageAny';
    case CLUBS_CREATE = 'clubs.create';

    public function scope(): string
    {
        return $this === self::CLUB_DELETE ? self::SCOPE_PROJECT : self::SCOPE_SYSTEM;
    }

    public function isSystem(): bool
    {
        return $this->scope() === self::SCOPE_SYSTEM;
    }

    public function holdsWhenArchived(): bool
    {
        return false;
    }

    public function isNeverForAgents(): bool
    {
        return false;
    }

    public function label(?string $locale = null): string
    {
        return $this->value;
    }
}
