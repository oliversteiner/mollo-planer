import { graphql } from '~/graphql/generated'

/** The ideas of the list (the numbers of the filters come from IdeaCounts). */
export const ideasQuery = graphql(`
  query Ideas($status: IdeaStatus, $forMe: Boolean, $first: Int!, $page: Int) {
    ideas(status: $status, forMe: $forMe, first: $first, page: $page) {
      data {
        id
        title
        description
        status
        draft
        createdAt
        adoptedAt
        viewerCanUpdate
        viewerCanAdopt
        viewerCanDiscard
        kind
        discardReason
        discardedAt
        isDraftValid
        draftProblems
        project { id name }
        author { id name isAgent }
        addressedTo { id name }
        adoptedBy { name }
        adoptedProject { id name }
        discardedBy { name }
        todos { id title project { id } }
      }
    }
  }
`)

/**
 * The numbers of the filters (UX rule 6): one count per filter as an alias, so no filter needs a request of its own.
 * forMeOpen: open proposals for the viewer; forMeAny: any proposal ever sent to the viewer (then «Für mich» shows).
 * One request for all of them: with the list the query would pass the complexity limit of the API.
 */
export const ideaCountsQuery = graphql(`
  query IdeaCounts {
    countAll: ideas(first: 1) { paginatorInfo { total } }
    countOpen: ideas(status: OPEN, first: 1) { paginatorInfo { total } }
    countAdopted: ideas(status: ADOPTED, first: 1) { paginatorInfo { total } }
    countDiscarded: ideas(status: DISCARDED, first: 1) { paginatorInfo { total } }
    forMeOpen: ideas(forMe: true, status: OPEN, first: 1) { paginatorInfo { total } }
    forMeAny: ideas(forMe: true, first: 1) { paginatorInfo { total } }
  }
`)

/** Open proposals for the viewer: the number at the menu entry and on the dashboard. */
export const proposalsForMeQuery = graphql(`
  query ProposalsForMe {
    me { id openProposalsForMe }
  }
`)

/** Adopt a proposal; with dryRun the preview of the dialog (nothing is written). */
export const adoptIdeaMutation = graphql(`
  mutation AdoptIdea($id: ID!, $projectName: String, $dryRun: Boolean!) {
    adoptIdea(id: $id, projectName: $projectName, dryRun: $dryRun) {
      ok
      dryRun
      projectId
      changes { kind path id fields title }
      errors { path kind message }
      warnings { path email message }
    }
  }
`)

export const discardIdeaMutation = graphql(`
  mutation DiscardIdea($id: ID!, $reason: String) {
    discardIdea(id: $id, reason: $reason) { id status discardReason discardedAt }
  }
`)

export const createIdeaMutation = graphql(`
  mutation CreateIdea($input: CreateIdeaInput!) {
    createIdea(input: $input) { id title status }
  }
`)

export const updateIdeaMutation = graphql(`
  mutation UpdateIdea($id: ID!, $input: UpdateIdeaInput!) {
    updateIdea(id: $id, input: $input) { id title description status draft project { id name } }
  }
`)

export const setIdeaStatusMutation = graphql(`
  mutation SetIdeaStatus($id: ID!, $status: IdeaStatus!) {
    setIdeaStatus(id: $id, status: $status) { id status adoptedAt }
  }
`)

export const deleteIdeaMutation = graphql(`
  mutation DeleteIdea($id: ID!) {
    deleteIdea(id: $id) { id deletionId }
  }
`)
