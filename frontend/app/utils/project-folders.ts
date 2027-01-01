import { sortByName } from './project-filter'

/** As many folders a person may have (App\\Models\\ProjectFolder::LIMIT). */
export const MAX_FOLDERS = 30
export const MAX_FOLDER_NAME = 60

export interface ProjectFolder {
  id: string
  name: string
  icon?: string | null
}

export interface FolderProject {
  id: string
  name: string
  icon?: string | null
  folderId?: string | null
}

export interface FolderGroup<T extends FolderProject> {
  folder: ProjectFolder
  projects: T[]
}

/**
 * The projects without a folder, then the folders in their order, each with its projects. A folder that is gone counts
 * as none, so no project is ever lost from the list.
 */
export function groupByFolder<T extends FolderProject>(projects: readonly T[], folders: readonly ProjectFolder[]): { loose: T[], groups: FolderGroup<T>[] } {
  const known = new Set(folders.map(folder => folder.id))

  return {
    loose: projects.filter(project => !project.folderId || !known.has(project.folderId)),
    groups: folders.map(folder => ({ folder, projects: projects.filter(project => project.folderId === folder.id) }))
  }
}

/** The same for the sidebar: alphabetical inside every group. */
export function sidebarGroups<T extends FolderProject>(projects: readonly T[], folders: readonly ProjectFolder[]) {
  return groupByFolder(sortByName(projects), folders)
}

/** Why a name is refused, or null; `others` are the names of the other folders. Same rules as the server. */
export function folderNameProblem(name: string, others: readonly string[]): 'nameShort' | 'nameTaken' | null {
  const wanted = name.trim().toLowerCase()

  if ([...wanted].length < 2) {
    return 'nameShort'
  }

  return others.some(other => other.trim().toLowerCase() === wanted) ? 'nameTaken' : null
}

/** One row of «Ordner verwalten». A removed one stays in the list until it is saved. */
export interface FolderRow {
  uid: string
  /** Missing: a new folder. */
  id?: string
  name: string
  icon: string | null
  removed: boolean
}

export function folderRows(folders: readonly ProjectFolder[]): FolderRow[] {
  return folders.map(({ id, name, icon }) => ({ uid: id, id, name, icon: icon ?? null, removed: false }))
}

/** What is sent: the rows that stay, in their order, and the ids to delete. */
export function folderChanges(rows: readonly FolderRow[]) {
  return {
    folders: rows.filter(row => !row.removed).map(({ id, name, icon }) => ({ ...(id ? { id } : {}), name: name.trim(), icon })),
    deleteIds: rows.filter(row => row.removed && row.id).map(row => row.id!)
  }
}
