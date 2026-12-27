<?php

namespace App\Support;

use App\Core\Rights\CoreRight;
use App\Core\Rights\RightsCatalog;
use App\Enums\Right;

/**
 * Registers the rights of the planner (App\Enums\Right) with the base (Auftrag 125, K2b). Bound in AppServiceProvider;
 * also usable without a booted app (data providers of tests).
 */
final class PlannerRights
{
    public static function catalog(): RightsCatalog
    {
        return new RightsCatalog(
            appRights: Right::cases(),
            viewAllAreas: Right::PROJECTS_VIEW_ALL,
            manageAllAreas: Right::PROJECTS_MANAGE_ANY,
            deleteArea: Right::PROJECT_DELETE,
            createArea: Right::PROJECTS_CREATE,
            // The order of the GraphQL enum Right.
            coreBefore: [
                CoreRight::MEMBERS_MANAGE->value => Right::MILESTONE_CREATE,
                CoreRight::OWNER_MANAGE->value => Right::MILESTONE_CREATE,
                CoreRight::USERS_MANAGE->value => Right::TEMPLATES_MANAGE,
                CoreRight::ROLES_MANAGE->value => Right::TEMPLATES_MANAGE,
                CoreRight::SETTINGS_MANAGE->value => Right::BILLING_MANAGE,
                CoreRight::SYSTEM_VIEW->value => Right::BILLING_MANAGE,
                CoreRight::DATABASE_VIEW->value => Right::BILLING_MANAGE,
            ],
        );
    }
}
