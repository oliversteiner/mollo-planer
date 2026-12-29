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
    /** The id of an account, stored as a reference and never as a name. */
    case USER;
}
