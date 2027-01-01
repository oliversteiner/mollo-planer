<?php

namespace App\GraphQL\Resolvers;

use App\GraphQL\Concerns\ResolvesViewer;
use App\Models\Idea;
use Illuminate\Support\Facades\Gate;
use Nuwave\Lighthouse\Support\Contracts\GraphQLContext;

/**
 * Idea.viewerCanUpdate: only the author changes an idea. viewerCanAdopt, viewerCanDiscard: proposals (Auftrag 83).
 * viewerCanArchive: archive and bring back; viewerCanMarkImplemented: an open or discarded proposal only its recipient (Auftrag 110).
 */
class IdeaViewerCan
{
    use ResolvesViewer;

    public function update(Idea $idea, array $args, GraphQLContext $context): bool
    {
        return Gate::forUser($this->viewer($context))->allows('update', $idea);
    }

    public function adopt(Idea $idea, array $args, GraphQLContext $context): bool
    {
        return Gate::forUser($this->viewer($context))->allows('adopt', $idea);
    }

    public function archive(Idea $idea, array $args, GraphQLContext $context): bool
    {
        return Gate::forUser($this->viewer($context))->allows('archive', $idea);
    }

    public function markImplemented(Idea $idea, array $args, GraphQLContext $context): bool
    {
        return Gate::forUser($this->viewer($context))->allows('markImplemented', $idea);
    }

    public function discard(Idea $idea, array $args, GraphQLContext $context): bool
    {
        return Gate::forUser($this->viewer($context))->allows('discard', $idea);
    }
}
