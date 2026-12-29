<?php

namespace App\Core\Activity;

/** What happened to the subject (docs/protokoll.md §4). At most 20 characters, stored as it is. */
enum ActivityAction: string
{
    case CREATED = 'created';
    case UPDATED = 'updated';
    case MOVED = 'moved';
    case DELETED = 'deleted';
    case RESTORED = 'restored';
    /** Deleted for good. */
    case PURGED = 'purged';
    case ARCHIVED = 'archived';
    case UNARCHIVED = 'unarchived';
    case ASSIGNED = 'assigned';
    case GRANTED = 'granted';
    case REVOKED = 'revoked';
    case APPROVED = 'approved';
    case REJECTED = 'rejected';
    case RESET = 'reset';
}
