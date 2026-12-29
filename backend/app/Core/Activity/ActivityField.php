<?php

namespace App\Core\Activity;

/**
 * How a field may appear in the log. A field without an entry never appears, so a new column with a secret stays out until
 * somebody lists it.
 */
enum ActivityField
{
    /** Old and new value. */
    case VALUE;
    /** Only that it changed: long texts, and names and addresses of people. */
    case TEXT;
    /** The id of an account, stored as a reference and never as a name. A change is an entry of its own (ASSIGNED). */
    case USER;
    /** The id of the element it belongs to. A change is an entry of its own (MOVED). */
    case PARENT;
    /**
     * The place among its siblings. A changed number alone is no event, because every move and deletion renumbers the
     * others: only the one who moves an element records it.
     */
    case PLACE;

    /** What a change of such a field is called; null: a change is not recorded by itself. */
    public function action(): ?ActivityAction
    {
        return match ($this) {
            self::VALUE, self::TEXT => ActivityAction::UPDATED,
            self::USER => ActivityAction::ASSIGNED,
            self::PARENT => ActivityAction::MOVED,
            self::PLACE => null,
        };
    }
}
