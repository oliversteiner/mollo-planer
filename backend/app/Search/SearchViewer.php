<?php

namespace App\Search;

use App\Models\User;
use Illuminate\Contracts\Auth\Authenticatable;
use InvalidArgumentException;

/** The base hands the viewer over as an Authenticatable; the kinds of the planner work with the User model. */
final class SearchViewer
{
    public static function of(Authenticatable $viewer): User
    {
        return $viewer instanceof User ? $viewer : throw new InvalidArgumentException('The search needs a User.');
    }
}
