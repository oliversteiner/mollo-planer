<?php

namespace App\Policies;

use App\Enums\Right;
use App\Models\Idea;
use App\Models\User;
use App\Support\Rights;

/**
 * Ideas are private (docs/auftrag-m6.md §2.2): the author reads and changes them; with ideas.viewAny others
 * may read, never change. Creating needs ideas.create.
 *
 * A proposal (Auftrag 83) is also seen by the person it is addressed to. Only that person adopts it; that person or the
 * author discards it. The author changes it only while it is open; its status changes only by adopting or discarding.
 */
class IdeaPolicy
{
    public function create(User $user): bool
    {
        return Rights::allows($user, Right::IDEAS_CREATE);
    }

    public function view(User $user, Idea $idea): bool
    {
        return $this->isAuthor($user, $idea) || $this->isRecipient($user, $idea) || Rights::allows($user, Right::IDEAS_VIEW_ANY);
    }

    public function update(User $user, Idea $idea): bool
    {
        return $this->isAuthor($user, $idea) && (! $idea->isProposal() || $idea->isOpen());
    }

    /** setIdeaStatus: a private idea only; a proposal is adopted or discarded. */
    public function setStatus(User $user, Idea $idea): bool
    {
        return $this->isAuthor($user, $idea) && ! $idea->isProposal();
    }

    /**
     * Put the idea into a project (importPlan with ideaId, adoptIdea): a private idea by its author, as before; a
     * proposal only by the person it is addressed to, and only while it is open.
     */
    public function adopt(User $user, Idea $idea): bool
    {
        if (! $idea->isProposal()) {
            return $this->isAuthor($user, $idea);
        }

        return $this->isRecipient($user, $idea) && $idea->isOpen();
    }

    /** discardIdea: an open proposal, by the person it is addressed to or by its author. */
    public function discard(User $user, Idea $idea): bool
    {
        return $idea->isProposal() && $idea->isOpen() && ($this->isRecipient($user, $idea) || $this->isAuthor($user, $idea));
    }

    public function delete(User $user, Idea $idea): bool
    {
        return $this->update($user, $idea);
    }

    public function restore(User $user, Idea $idea): bool
    {
        return $this->isAuthor($user, $idea);
    }

    public function forceDelete(User $user, Idea $idea): bool
    {
        return $this->isAuthor($user, $idea);
    }

    private function isAuthor(User $user, Idea $idea): bool
    {
        return (int) $idea->user_id === (int) $user->getKey();
    }

    private function isRecipient(User $user, Idea $idea): bool
    {
        return $idea->addressed_to_user_id !== null && (int) $idea->addressed_to_user_id === (int) $user->getKey();
    }
}
