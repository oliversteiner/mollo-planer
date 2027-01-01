<?php

namespace App\GraphQL\Mutations;

use App\GraphQL\Concerns\ResolvesViewer;
use App\Models\Project;
use App\Models\ProjectFolder;
use App\Models\User;
use App\Services\ProjectFolders;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Validation\ValidationException;
use Nuwave\Lighthouse\Support\Contracts\GraphQLContext;

/** The personal folders for projects (Auftrag 117): always those of the logged-in person. */
class ProjectFolderMutations
{
    use ResolvesViewer;

    public function __construct(private readonly ProjectFolders $folders) {}

    /**
     * @param  array{name: string, icon?: string|null, projectId?: int|string|null}  $args
     *
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function create(mixed $root, array $args, GraphQLContext $context): ProjectFolder
    {
        $viewer = $this->viewer($context);
        $project = isset($args['projectId']) ? $this->visibleProject($viewer, $args['projectId']) : null;

        return $this->folders->create($viewer, $args['name'], $args['icon'] ?? null, $project);
    }

    /**
     * @param  array{folders: list<array{id?: int|string|null, name: string, icon?: string|null}>, deleteIds?: list<int|string>|null}  $args
     * @return Collection<int, ProjectFolder>
     *
     * @throws ValidationException
     */
    public function save(mixed $root, array $args, GraphQLContext $context): Collection
    {
        return $this->folders->save($this->viewer($context), $args['folders'], $args['deleteIds'] ?? []);
    }

    /**
     * @param  array{id: int|string}  $args
     */
    public function delete(mixed $root, array $args, GraphQLContext $context): ?ProjectFolder
    {
        return $this->folders->delete($this->viewer($context), $args['id']);
    }

    /**
     * @param  array{projectId: int|string, folderId?: int|string|null}  $args
     *
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function assign(mixed $root, array $args, GraphQLContext $context): Project
    {
        $viewer = $this->viewer($context);
        $project = $this->visibleProject($viewer, $args['projectId']);
        $this->folders->assign($viewer, $project, $args['folderId'] ?? null);

        return $project;
    }

    /**
     * Seeing a project is enough: with projects.viewAll without being a member.
     *
     * @throws AuthorizationException
     */
    private function visibleProject(User $viewer, int|string $id): Project
    {
        return Project::query()->visibleTo($viewer)->find($id) ?? throw new AuthorizationException;
    }
}
