import { graphql } from '~/graphql/generated'

/** Search by reference (Auftrag 127): what a text names, like k-1460. */
export const globalSearchQuery = graphql(`
  query GlobalSearch($query: String!, $projectId: ID) {
    globalSearch(query: $query, projectId: $projectId) {
      refs { kind id ref title context projectId status trashed archived }
      missing
    }
  }
`)
