<?php

namespace App\Policies;

use App\Models\ProjectFolder;
use App\Models\User;

/** Folders are personal (Auftrag 117): only the own ones, admins included. Agent accounts have none. */
class ProjectFolderPolicy
{
    public function create(User $user): bool
    {
        return ! $user->isAgent();
    }

    public function delete(User $user, ProjectFolder $folder): bool
    {
        return (int) $folder->user_id === (int) $user->getKey();
    }
}
