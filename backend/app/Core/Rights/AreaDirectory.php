<?php

namespace App\Core\Rights;

/**
 * Finds the areas of the app and who is in them (Auftrag 126, K3a). The app implements it and binds it in its service
 * provider; in the planner an area is a project. It answers without asking for rights: the caller checks them with
 * App\Support\Rights.
 */
interface AreaDirectory
{
    /** The area with this id, null if there is none. */
    public function find(int|string $id): ?RightsScope;

    /**
     * Ids of the people who are members of the area.
     *
     * @return list<int>
     */
    public function memberIds(RightsScope $area): array;
}
