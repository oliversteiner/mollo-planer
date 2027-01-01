<?php

namespace App\GraphQL\Builders;

use App\Enums\Right;
use App\Models\Idea;
use App\Models\User;
use App\Support\Rights;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\Builder;
use Nuwave\Lighthouse\Execution\ResolveInfo;
use Nuwave\Lighthouse\Support\Contracts\GraphQLContext;

/**
 * Query.ideas (docs/auftrag-m6.md §2.3): the ideas of the viewer, newest first. With ideas.viewAny all ideas,
 * or those of the author given with authorId (only with that right). Other people's ideas are for reading.
 * Proposals addressed to the viewer are there too; forMe keeps only those (Auftrag 83). Archived ideas come only with
 * archived, and then only they (Auftrag 110).
 */
class IdeaBuilder
{
    /**
     * @param  array{status?: string|null, projectId?: int|string|null, projectIds?: list<int|string>|null, withoutProject?: bool|null, authorId?: int|string|null, forMe?: bool|null, archived?: bool|null}  $args
     * @return Builder<Idea>
     *
     * @throws AuthorizationException
     */
    public function visible(mixed $root, array $args, GraphQLContext $context, ResolveInfo $resolveInfo): Builder
    {
        $viewer = $context->user();

        if (! $viewer instanceof User) {
            throw new AuthenticationException;
        }

        $all = Rights::allows($viewer, Right::IDEAS_VIEW_ANY);
        $projectIds = array_values(array_filter(array_map('intval', $args['projectIds'] ?? [])));
        $withoutProject = (bool) ($args['withoutProject'] ?? false);
        $authorId = $args['authorId'] ?? null;

        if ($authorId !== null && ! $all && (int) $authorId !== (int) $viewer->getKey()) {
            throw new AuthorizationException;
        }

        return Idea::query()
            ->visibleTo($viewer)
            ->archived((bool) ($args['archived'] ?? false))
            ->when($args['forMe'] ?? false, fn (Builder $query) => $query->where('addressed_to_user_id', $viewer->getKey()))
            ->when($authorId !== null, fn (Builder $query) => $query->where('user_id', $authorId))
            ->when(isset($args['status']), fn (Builder $query) => $query->where('status', $args['status']))
            ->when(isset($args['projectId']), fn (Builder $query) => $query->where('project_id', $args['projectId']))
            // Projects chosen in the filter, with or without «no project» (Auftrag 90).
            ->when($projectIds !== [] || $withoutProject, fn (Builder $query) => $query->where(fn (Builder $any) => $any
                ->when($projectIds !== [], fn (Builder $in) => $in->whereIn('project_id', $projectIds))
                ->when($withoutProject, fn (Builder $none) => $none->orWhereNull('project_id'))))
            // The archive shows first what was archived last; that is what a message after archiving leads to.
            ->when((bool) ($args['archived'] ?? false), fn (Builder $query) => $query->orderByDesc('archived_at'))
            ->orderByDesc('created_at')
            ->orderByDesc('id');
    }
}
