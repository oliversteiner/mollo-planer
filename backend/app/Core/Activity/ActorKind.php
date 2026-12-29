<?php

namespace App\Core\Activity;

/** Who acted (docs/protokoll.md §4): a person, an agent account, or nobody signed in (scheduler, command). */
enum ActorKind: string
{
    case USER = 'user';
    case AGENT = 'agent';
    case SYSTEM = 'system';
}
