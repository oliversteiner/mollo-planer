<?php

namespace App\Policies;

use App\Enums\IdeaState;
use App\Enums\Right;
use App\Models\Idea;
use App\Models\User;
use App\Support\Rights;
use Illuminate\Auth\Access\Response;
use Illuminate\Support\Facades\DB;

/**
 * Ideas are private (docs/auftrag-m6.md §2.2): the author reads and changes them. With ideas.viewAny (admins) others
 * read and, since Auftrag 90, change them too. An idea shown to its project (visible_to_project) is read by the members.
 * Creating needs ideas.create.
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
        return $this->isAuthor($user, $idea) || $this->isRecipient($user, $idea) || Rights::allows($user, Right::IDEAS_VIEW_ANY) || $this->isSharedWithProject($user, $idea);
    }

    /**
     * Auftrag 90: the author, an admin (ideas.viewAny) and, for a proposal, the person it is addressed to change an
     * idea. An adopted idea is locked, with a message; a proposal changes only while it is open.
     */
    public function update(User $user, Idea $idea): Response
    {
        if (! $this->isAuthor($user, $idea) && ! Rights::allows($user, Right::IDEAS_VIEW_ANY) && ! $this->isRecipient($user, $idea)) {
            return Response::deny();
        }

        if ($idea->status === IdeaState::ADOPTED) {
            return Response::deny(__('ideas.adopted_locked'));
        }

        return ! $idea->isProposal() || $idea->isOpen() ? Response::allow() : Response::deny();
    }

    /**
     * Archive and bring back (Auftrag 110): the people who may change the idea while it is open,
     * whatever its status is now. Archiving is no editing.
     */
    public function archive(User $user, Idea $idea): bool
    {
        return $this->isAuthor($user, $idea) || $this->isRecipient($user, $idea) || Rights::allows($user, Right::IDEAS_VIEW_ANY);
    }

    /**
     * markIdeaImplemented (Auftrag 110): as archive. It also adopts the idea, so until a proposal is adopted, only the
     * person it is addressed to marks it, a discarded one too; the author and admins see its state.
     */
    public function markImplemented(User $user, Idea $idea): Response
    {
        if (! $this->archive($user, $idea)) {
            return Response::deny();
        }

        return ! $idea->isProposal() || $idea->status === IdeaState::ADOPTED || $this->isRecipient($user, $idea)
            ? Response::allow()
            : Response::deny(__('ideas.implemented_by_recipient'));
    }

    /** setIdeaStatus: a private idea only, by its author or an admin; a proposal is adopted or discarded. */
    public function setStatus(User $user, Idea $idea): bool
    {
        return ($this->isAuthor($user, $idea) || Rights::allows($user, Right::IDEAS_VIEW_ANY)) && ! $idea->isProposal();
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
        return $this->isAuthor($user, $idea) && (! $idea->isProposal() || $idea->isOpen());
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

    /** The idea belongs to a project, is shown to it, and the person is a member. */
    private function isSharedWithProject(User $user, Idea $idea): bool
    {
        return $idea->visible_to_project && $idea->project_id !== null
            && DB::table('project_user')->where('project_id', $idea->project_id)->where('user_id', $user->getKey())->exists();
    }

    private function isRecipient(User $user, Idea $idea): bool
    {
        return $idea->addressed_to_user_id !== null && (int) $idea->addressed_to_user_id === (int) $user->getKey();
    }
}
