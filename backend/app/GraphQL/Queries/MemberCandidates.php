<?php

namespace App\GraphQL\Queries;

use App\Core\Rights\AreaDirectory;
use App\Core\Rights\CoreRight;
use App\GraphQL\Concerns\ResolvesViewer;
use App\Models\User;
use App\Support\Rights;
use Nuwave\Lighthouse\Support\Contracts\GraphQLContext;

/**
 * People who can be taken into an area, in the planner a project (docs/fix-m1-mitglieder.md §1.1):
 * all approved people, by name, with whether they are a member already. Names
 * and avatars only, no e-mail address and no security status.
 *
 * With a project: for people who may manage its members. Without (the dialog
 * "new project"): for people who may create projects. Others get nothing.
 * All people at once is fine for the expected size; beyond about 500 people
 * this needs a search on the server.
 *
 * Belongs to the base (Auftrag 126, K3a): it knows the area only through AreaDirectory and the right to create one only
 * through the RightsCatalog. The names projectId and MemberCandidates are those of the schema.
 */
class MemberCandidates
{
    use ResolvesViewer;

    public function __construct(private readonly AreaDirectory $areas) {}

    /**
     * @param  array{projectId?: int|string|null}  $args
     * @return list<array{id: int, name: string, avatarUrl: string|null, isMember: bool, isAgent: bool}>
     */
    public function __invoke(mixed $root, array $args, GraphQLContext $context): array
    {
        $viewer = $this->viewer($context);
        $projectId = $args['projectId'] ?? null;
        $memberIds = [];

        if ($projectId !== null) {
            $area = $this->areas->find($projectId);

            if ($area === null || ! Rights::allows($viewer, CoreRight::MEMBERS_MANAGE, $area)) {
                return [];
            }

            $memberIds = $this->areas->memberIds($area);
        } elseif (! Rights::allows($viewer, Rights::catalog()->createArea)) {
            return [];
        }

        return User::query()
            ->whereNotNull('approved_at')
            ->whereNull('deactivated_at')
            ->orderBy('name')
            ->get(['id', 'name', 'avatar_path', 'is_agent'])
            ->map(fn (User $user): array => [
                'id' => (int) $user->id,
                'name' => $user->name,
                'avatarUrl' => $user->avatar_url,
                'isMember' => in_array((int) $user->id, $memberIds, true),
                'isAgent' => $user->isAgent(),
            ])
            ->all();
    }
}
