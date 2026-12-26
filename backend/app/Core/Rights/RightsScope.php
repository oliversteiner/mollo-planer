<?php

namespace App\Core\Rights;

use Illuminate\Contracts\Auth\Authenticatable;

/**
 * An area in which people have a role and therefore rights (Auftrag 125, docs/kit-landkarte.md). A project is one kind
 * of area; another app has others. App\Support\Rights answers "may this person do this here?" from this contract alone
 * and never asks what the area is.
 *
 * An area that is kept in the database and read through queries (Models\Concerns\VisibleToViewer,
 * Rights::constrainToVisibleProjects) also has a relation "members" and a column "archived_at".
 */
interface RightsScope
{
    /**
     * The kind of the area: the scope of the rights and roles that count in it (Right::scope(), Role::$scope). Rights and
     * roles of another kind grant nothing here.
     */
    public function rightsKind(): string;

    /**
     * The id of the area, unique within its kind.
     *
     * @return int|string|null
     */
    public function getKey();

    /** Id of the role the person has in this area, null if they are not a member. */
    public function roleIdOf(Authenticatable $user): ?int;

    /** Archived: only the rights that hold when archived are left. */
    public function isArchived(): bool;
}
