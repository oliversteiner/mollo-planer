<?php

namespace App\GraphQL\Queries;

use App\GraphQL\Concerns\ResolvesViewer;
use App\Models\ProjectFolder;
use App\Services\ProjectFolders as Folders;
use Illuminate\Database\Eloquent\Collection;
use Nuwave\Lighthouse\Support\Contracts\GraphQLContext;

/** projectFolders (Auftrag 117): the own folders in their order. */
class ProjectFolders
{
    use ResolvesViewer;

    public function __construct(private readonly Folders $folders) {}

    /**
     * @param  array<string, mixed>  $args
     * @return Collection<int, ProjectFolder>
     */
    public function __invoke(mixed $root, array $args, GraphQLContext $context): Collection
    {
        return $this->folders->of($this->viewer($context));
    }
}
