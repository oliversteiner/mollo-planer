<?php

namespace App\GraphQL\Mutations;

use App\GraphQL\Concerns\ResolvesViewer;
use App\Models\User;
use App\Rules\KeepsProjectHolders;
use App\Services\AccountChange;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Nuwave\Lighthouse\Support\Contracts\GraphQLContext;

/**
 * updateUser. The schema checks the rules first (@can, @validator); a new system role is checked again under the lock of
 * AccountChange.
 */
class UpdateUser
{
    use ResolvesViewer;

    /**
     * @param  array{id: int|string, name?: string, email?: string, role?: string, activity?: mixed}  $args
     */
    public function __invoke(mixed $root, array $args, GraphQLContext $context): User
    {
        $input = Arr::except($args, ['id']);

        if (! array_key_exists('role', $input)) {
            return $this->save(User::findOrFail($args['id']), $input);
        }

        return AccountChange::run(function (?User $actor) use ($args, $input): User {
            $user = User::findOrFail($args['id']);
            Gate::forUser($actor)->authorize('update', [$user, $input]);
            Validator::validate(['input' => $input], ['input.role' => [new KeepsProjectHolders($user)]]);

            return $this->save($user, $input);
        }, $this->viewer($context));
    }

    /**
     * @param  array<string, mixed>  $input
     */
    private function save(User $user, array $input): User
    {
        $user->fill($input)->save();

        return $user->refresh();
    }
}
