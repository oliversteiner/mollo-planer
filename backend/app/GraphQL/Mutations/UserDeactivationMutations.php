<?php

namespace App\GraphQL\Mutations;

use App\GraphQL\Concerns\ConfirmsPassword;
use App\GraphQL\Concerns\ResolvesViewer;
use App\Models\User;
use App\Services\UserDeactivation;
use Nuwave\Lighthouse\Support\Contracts\GraphQLContext;

/**
 * deactivateUser and reactivateUser (Auftrag 111). The right users.manage is checked by the schema (@can), the limits by
 * the service; both ask for a recent password confirmation.
 */
class UserDeactivationMutations
{
    use ConfirmsPassword, ResolvesViewer;

    public function __construct(private readonly UserDeactivation $deactivation) {}

    /**
     * @param  array{userId: int|string}  $args
     */
    public function deactivate(mixed $root, array $args, GraphQLContext $context): User
    {
        $this->requireRecentPasswordConfirmation();
        $user = User::findOrFail($args['userId']);
        $this->deactivation->deactivate($user, $this->viewer($context));

        return $user;
    }

    /**
     * @param  array{userId: int|string}  $args
     */
    public function reactivate(mixed $root, array $args, GraphQLContext $context): User
    {
        $this->requireRecentPasswordConfirmation();
        $user = User::findOrFail($args['userId']);
        $this->deactivation->reactivate($user, $this->viewer($context));

        return $user;
    }
}
