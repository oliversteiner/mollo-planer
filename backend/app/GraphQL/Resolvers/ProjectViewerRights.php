<?php

namespace App\GraphQL\Resolvers;

use App\Core\Rights\RightsScope;
use App\Enums\Right;
use App\GraphQL\Concerns\ResolvesViewer;
use App\Support\Rights;
use Nuwave\Lighthouse\Support\Contracts\GraphQLContext;

/**
 * Project.viewerRights: what the viewer may do in this area (a project).
 */
class ProjectViewerRights
{
    use ResolvesViewer;

    /**
     * @param  array<string, mixed>  $args
     * @return list<Right>
     */
    public function __invoke(RightsScope $scope, array $args, GraphQLContext $context): array
    {
        return Rights::rightsOf($this->viewer($context), $scope);
    }
}
