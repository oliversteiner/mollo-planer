<?php

namespace Tests\Fixtures;

use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use LogicException;

/**
 * An account in an app that is not the planner (Auftrag 126, K3a): the same User, but every method of the trait
 * HasPlannerRelations fails. It extends User because the base asks for that type (App\Support\Rights).
 */
class AccountOnly extends User
{
    protected $table = 'users';

    public function getForeignKey(): string
    {
        return 'user_id';
    }

    public function getMorphClass(): string
    {
        return (new User)->getMorphClass();
    }

    public function projects(): BelongsToMany
    {
        throw new LogicException('The base used a relation of the planner.');
    }
}
