<?php

namespace App\Models\Contracts;

use App\Core\Rights\InRightsScope;
use App\Models\Project;

/**
 * A model that lives inside a project. Policies use this to find the
 * project whose permission table applies.
 */
interface BelongsToProject extends InRightsScope
{
    public function owningProject(): Project;
}
