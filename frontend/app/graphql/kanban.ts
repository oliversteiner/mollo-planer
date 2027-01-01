import { graphql } from '~/graphql/generated'

/** The board: the numbers of every column and only the cards the page shows; `columns` says how many. */
export const kanbanBoardQuery = graphql(`
  query KanbanBoard($projectId: ID!, $filter: KanbanFilterInput, $grouped: Boolean!, $columns: [KanbanColumnInput!]) {
    kanbanBoard(projectId: $projectId, filter: $filter, grouped: $grouped, columns: $columns) {
      milestoneCount
      total
      scopeTotal
      grouped
      formerMembers { id name avatarUrl isAgent }
      columns {
        status
        total
        scopeTotal
        tasks { ...KanbanCard }
        todoTotal
        todos {
          todo { id title milestone { id title release { version } } }
          total
          tasks { ...KanbanCard }
        }
      }
    }
  }

  fragment KanbanCard on Task {
    id
    title
    icon
    status
    dueDate
    commentCount
    labels { id name color position }
    assignee { id name avatarUrl isAgent }
    todo { id title }
    viewerCanUpdate
    viewerCanDelete
  }
`)

/** The milestones to choose from. */
export const kanbanMilestonesQuery = graphql(`
  query KanbanMilestones($projectId: ID!) {
    project(id: $projectId) {
      id
      milestones { id title release { version status } }
    }
  }
`)
