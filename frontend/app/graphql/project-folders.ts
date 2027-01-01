import { graphql } from '~/graphql/generated'

/** The personal folders for projects (Auftrag 117). */
export const createProjectFolderMutation = graphql(`
  mutation CreateProjectFolder($name: String!, $icon: String, $projectId: ID) {
    createProjectFolder(name: $name, icon: $icon, projectId: $projectId) { id name icon }
  }
`)

/** Names, icons, order, new and deleted folders together: all or nothing. */
export const saveProjectFoldersMutation = graphql(`
  mutation SaveProjectFolders($folders: [ProjectFolderInput!]!, $deleteIds: [ID!]) {
    saveProjectFolders(folders: $folders, deleteIds: $deleteIds) { id name icon }
  }
`)

export const deleteProjectFolderMutation = graphql(`
  mutation DeleteProjectFolder($id: ID!) {
    deleteProjectFolder(id: $id) { id }
  }
`)

export const assignProjectToFolderMutation = graphql(`
  mutation AssignProjectToFolder($projectId: ID!, $folderId: ID) {
    assignProjectToFolder(projectId: $projectId, folderId: $folderId) { id folderId }
  }
`)
