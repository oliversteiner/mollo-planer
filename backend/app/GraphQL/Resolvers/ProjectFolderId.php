<?php

namespace App\GraphQL\Resolvers;

use App\GraphQL\Concerns\ResolvesViewer;
use App\Models\Project;
use GraphQL\Deferred;
use Nuwave\Lighthouse\Execution\BatchLoader\BatchLoaderRegistry;
use Nuwave\Lighthouse\Execution\ResolveInfo;
use Nuwave\Lighthouse\Support\Contracts\GraphQLContext;

/** Project.folderId (Auftrag 117): the folder in which the logged-in person keeps the project, or null. */
class ProjectFolderId
{
    use ResolvesViewer;

    /**
     * @param  array<string, mixed>  $args
     */
    public function __invoke(Project $project, array $args, GraphQLContext $context, ResolveInfo $resolveInfo): Deferred
    {
        $userId = (int) $this->viewer($context)->getKey();

        return BatchLoaderRegistry::instance(
            $resolveInfo->path,
            fn (): ProjectFolderIdBatchLoader => new ProjectFolderIdBatchLoader($userId),
        )->load($project->getKey());
    }
}
