<?php

namespace App\Policies\Concerns;

use App\Core\Rights\InRightsScope;
use App\Core\Rights\RegisteredRight;
use App\Core\Rights\RightsScope;
use App\Models\User;
use App\Support\Rights;
use Illuminate\Auth\Access\AuthorizationException;

trait ChecksProjectAbilities
{
    /**
     * Ask the rights of the area (a project) the model is or lives in. Refused because
     * the area is archived: the denial says so (Rights::refusedByArchive).
     */
    protected function allows(User $user, RightsScope|InRightsScope $model, RegisteredRight $right): bool
    {
        $scope = $model instanceof RightsScope ? $model : $model->rightsScope();

        if (Rights::refusedByArchive($user, $right, $scope)) {
            $this->refuseAsArchived();
        }

        return Rights::allows($user, $right, $scope);
    }

    /**
     * Ends the check with the message for an archived project (Gate::inspect
     * turns it into a denial, so can() answers false).
     *
     * @throws AuthorizationException
     */
    protected function refuseAsArchived(): never
    {
        throw new AuthorizationException(__('projects.archived'));
    }
}
