import { useMutation, useQuery } from '@vue/apollo-composable'
import { assignProjectToFolderMutation, createProjectFolderMutation, deleteProjectFolderMutation, saveProjectFoldersMutation } from '~/graphql/project-folders'
import { sidebarProjectsQuery } from '~/graphql/projects'
import { helpDone } from '~/utils/help-done'
import type { FolderRow, ProjectFolder } from '~/utils/project-folders'
import { folderChanges } from '~/utils/project-folders'

export const HELP_FOLDER_CREATE = 'project-folder.create'
export const HELP_FOLDER_ASSIGN = 'project-folder.assign'

export interface FolderMove {
  project: { id: string, name: string }
  /** Opens with «Neuer Ordner …» selected. */
  createNew: boolean
  /** Where the menu was: the focus goes to the project at its new place there. */
  from: 'sidebar' | 'page'
}

/** The one dialog about folders that is open; they hang once in the layout (ProjectFolderDialogs). */
export function useFolderDialogs() {
  const move = useState<FolderMove | null>('folder-move', () => null)
  /** The manager: `focus` is the folder whose name takes the focus, or "new". */
  const manage = useState<{ focus?: string } | null>('folder-manage', () => null)
  const removing = useState<ProjectFolder | null>('folder-removing', () => null)
  /** The project that was moved last: its folder opens in the sidebar. */
  const moved = useState<string | null>('folder-moved', () => null)

  return { move, manage, removing, moved }
}

/** The projects, the archive and the folders of the person, from one query shared by the sidebar, the page and the dialogs. */
export function useFolderData(fetchPolicy: 'cache-and-network' | 'cache-first' = 'cache-first') {
  const { result, loading } = useQuery(sidebarProjectsQuery, null, { fetchPolicy })

  return {
    loading,
    loaded: computed(() => Boolean(result.value)),
    projects: computed(() => result.value?.projects ?? []),
    archived: computed(() => result.value?.archivedProjects ?? []),
    folders: computed<ProjectFolder[]>(() => result.value?.projectFolders ?? [])
  }
}

/** The changes. The list of the folders is loaded again before they resolve. */
export function useProjectFolders() {
  const { $apollo } = useNuxtApp()
  const reload = { refetchQueries: [{ query: sidebarProjectsQuery }], awaitRefetchQueries: true }
  const creating = useMutation(createProjectFolderMutation, reload)
  const saving = useMutation(saveProjectFoldersMutation, reload)
  const deleting = useMutation(deleteProjectFolderMutation, reload)
  // The answer holds the folder of the project; the cache shows it everywhere.
  const assigning = useMutation(assignProjectToFolderMutation)

  async function createWith(name: string, icon: string | null, projectId: string): Promise<ProjectFolder> {
    const result = await creating.mutate({ name: name.trim(), icon, projectId })
    helpDone(HELP_FOLDER_CREATE)
    helpDone(HELP_FOLDER_ASSIGN)

    return result!.data!.createProjectFolder
  }

  async function assign(projectId: string, folderId: string | null): Promise<void> {
    try {
      await assigning.mutate({ projectId, folderId })
    } catch (error) {
      // The folder may have been deleted in another window: show what there is now.
      await $apollo.query({ query: sidebarProjectsQuery, fetchPolicy: 'network-only' }).catch(() => undefined)
      throw error
    }
    helpDone(HELP_FOLDER_ASSIGN)
  }

  async function save(rows: readonly FolderRow[]): Promise<void> {
    await saving.mutate(folderChanges(rows))

    if (rows.some(row => !row.id && !row.removed)) {
      helpDone(HELP_FOLDER_CREATE)
    }
  }

  return { createWith, assign, save, remove: (id: string) => deleting.mutate({ id }) }
}
