<?php

namespace App\GraphQL\Mutations;

use App\GraphQL\Concerns\ResolvesViewer;
use App\Models\User;
use App\Services\UserDeletion;
use Illuminate\Validation\ValidationException;
use Nuwave\Lighthouse\Support\Contracts\GraphQLContext;

/**
 * deleteUser: returns the person as read before. The schema checks the rules first (@can, @validator), UserDeletion
 * again under its lock.
 */
class DeleteUser
{
    use ResolvesViewer;

    public function __construct(private readonly UserDeletion $deletion) {}

    /**
     * @param  array{id: int|string}  $args
     *
     * @throws ValidationException
     */
    public function __invoke(mixed $root, array $args, GraphQLContext $context): User
    {
        $user = User::findOrFail($args['id']);
        $refusal = $this->deletion->delete($user, $this->viewer($context));

        if ($refusal !== null) {
            throw ValidationException::withMessages(['id' => $refusal]);
        }

        return $user;
    }
}
