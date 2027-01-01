import { graphql } from '~/graphql/generated'

/** The ideas of the list (the numbers of the filters come from IdeaCounts). */
export const ideasQuery = graphql(`
  query Ideas($status: IdeaStatus, $forMe: Boolean, $archived: Boolean, $projectIds: [ID!], $withoutProject: Boolean, $first: Int!, $page: Int) {
    ideas(status: $status, forMe: $forMe, archived: $archived, projectIds: $projectIds, withoutProject: $withoutProject, first: $first, page: $page) {
      data {
        id
        title
        description
        status
        draft
        createdAt
        updatedAt
        visibleToProject
        adoptedAt
        archivedAt
        implementedRef
        implementedAt
        viewerCanArchive
        viewerCanMarkImplemented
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
 * forMeOpen: open proposals for the viewer; forMeAny: any proposal to the viewer outside the archive (then «Für mich»
 * shows). countArchive: the archive; the other numbers leave it out (Auftrag 110).
 * One request for all of them: with the list the query would pass the complexity limit of the API.
 */
export const ideaCountsQuery = graphql(`
  query IdeaCounts($projectIds: [ID!], $withoutProject: Boolean) {
    countAll: ideas(projectIds: $projectIds, withoutProject: $withoutProject, first: 1) { paginatorInfo { total } }
    countOpen: ideas(status: OPEN, projectIds: $projectIds, withoutProject: $withoutProject, first: 1) { paginatorInfo { total } }
    countAdopted: ideas(status: ADOPTED, projectIds: $projectIds, withoutProject: $withoutProject, first: 1) { paginatorInfo { total } }
    countDiscarded: ideas(status: DISCARDED, projectIds: $projectIds, withoutProject: $withoutProject, first: 1) { paginatorInfo { total } }
    countArchive: ideas(archived: true, projectIds: $projectIds, withoutProject: $withoutProject, first: 1) { paginatorInfo { total } }
    forMeOpen: ideas(forMe: true, status: OPEN, projectIds: $projectIds, withoutProject: $withoutProject, first: 1) { paginatorInfo { total } }
    forMeAny: ideas(forMe: true, projectIds: $projectIds, withoutProject: $withoutProject, first: 1) { paginatorInfo { total } }
  }
`)

/** The choice of the project filter: only projects in which the viewer reads ideas, with the number of the chosen status (Auftrag 90, 121 D1). */
export const ideaFilterOptionsQuery = graphql(`
  query IdeaFilterOptions($status: IdeaStatus, $forMe: Boolean, $archived: Boolean) {
    ideaFilterOptions(status: $status, forMe: $forMe, archived: $archived) {
      withoutProjectCount
      projects { count project { id name } }
    }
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
  mutation AdoptIdea($id: ID!, $projectId: ID, $projectName: String, $templateId: ID, $dryRun: Boolean!) {
    adoptIdea(id: $id, projectId: $projectId, projectName: $projectName, templateId: $templateId, dryRun: $dryRun) {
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
    updateIdea(id: $id, input: $input) { id title description status draft updatedAt visibleToProject project { id name } }
  }
`)

export const setIdeaStatusMutation = graphql(`
  mutation SetIdeaStatus($id: ID!, $status: IdeaStatus!, $reason: String) {
    setIdeaStatus(id: $id, status: $status, reason: $reason) { id status adoptedAt discardReason }
  }
`)

/** Where a linked idea is: in the archive or not (a link names only its id; Auftrag 110). */
export const ideaPlaceQuery = graphql(`
  query IdeaPlace($id: ID!) {
    idea(id: $id) { id archivedAt }
  }
`)

export const archiveIdeaMutation = graphql(`
  mutation ArchiveIdea($id: ID!) {
    archiveIdea(id: $id) { id archivedAt }
  }
`)

export const unarchiveIdeaMutation = graphql(`
  mutation UnarchiveIdea($id: ID!) {
    unarchiveIdea(id: $id) { id archivedAt }
  }
`)

/** The idea was done outside the planner, or with a todo that is there already: adopted and archived. */
export const markIdeaImplementedMutation = graphql(`
  mutation MarkIdeaImplemented($id: ID!, $implementedRef: String, $implementedAt: Date, $todoId: ID) {
    markIdeaImplemented(id: $id, implementedRef: $implementedRef, implementedAt: $implementedAt, todoId: $todoId) {
      id
      status
      archivedAt
      implementedRef
      implementedAt
    }
  }
`)

/** The todos to choose from as what an idea was implemented with. */
export const ideaTodoChoiceQuery = graphql(`
  query IdeaTodoChoice($projectId: ID!) {
    todos(projectId: $projectId) { id title }
  }
`)

export const deleteIdeaMutation = graphql(`
  mutation DeleteIdea($id: ID!) {
    deleteIdea(id: $id) { id deletionId }
  }
`)
