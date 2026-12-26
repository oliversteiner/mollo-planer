<?php

namespace App\Core\Rights;

/**
 * Something that lives in an area (a task in a project): its rights are those of the area.
 */
interface InRightsScope
{
    public function rightsScope(): RightsScope;
}
