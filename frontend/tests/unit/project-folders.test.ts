import { describe, expect, it } from 'vitest'
import { folderChanges, folderNameProblem, folderRows, groupByFolder, sidebarGroups } from '../../app/utils/project-folders'

const folders = [{ id: '2', name: 'Kunden', icon: 'briefcase' }, { id: '1', name: 'Apps', icon: null }]
const projects = [
  { id: '10', name: 'Zebra', folderId: '2' },
  { id: '11', name: 'Ärzte', folderId: '2' },
  { id: '12', name: 'Lose', folderId: null },
  { id: '13', name: 'Verwaist', folderId: '99' }
]

describe('project folders', () => {
  it('keeps the order of the folders and loses no project, not even one of a deleted folder', () => {
    const { loose, groups } = groupByFolder(projects, folders)

    expect(loose.map(project => project.id)).toEqual(['12', '13'])
    expect(groups.map(group => [group.folder.name, group.projects.length])).toEqual([['Kunden', 2], ['Apps', 0]])
  })

  it('sorts by name inside a folder', () => {
    expect(sidebarGroups(projects, folders).groups[0]!.projects.map(project => project.name)).toEqual(['Ärzte', 'Zebra'])
  })

  it('refuses short and taken names', () => {
    expect(folderNameProblem(' a ', [])).toBe('nameShort')
    expect(folderNameProblem(' KUNDEN ', ['Kunden'])).toBe('nameTaken')
    expect(folderNameProblem('Kunden 2', ['Kunden'])).toBeNull()
  })

  it('sends the rows that stay, in order, and the ids to delete; a new row that was removed is not sent', () => {
    const rows = folderRows(folders)
    rows[0]!.removed = true
    rows.push({ uid: 'new-1', name: ' Neu ', icon: null, removed: false })

    expect(folderChanges(rows)).toEqual({ folders: [{ id: '1', name: 'Apps', icon: null }, { name: 'Neu', icon: null }], deleteIds: ['2'] })
  })
})
