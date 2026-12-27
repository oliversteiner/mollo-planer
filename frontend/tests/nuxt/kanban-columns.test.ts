import { beforeEach, describe, expect, it } from 'vitest'
import { useKanbanColumns } from '~/composables/useKanbanColumns'

const KEY = 'mollo.kanban.closedColumns'

describe('useKanbanColumns', () => {
  beforeEach(() => localStorage.clear())

  it('closes ideas and planned tasks at first', () => {
    expect(useKanbanColumns().closed.value).toEqual(['IDEA', 'PLANNED'])
  })

  it('starts with all open for whoever had ideas switched on, until something is remembered', () => {
    localStorage.setItem('mollo.kanban.showIdeas', '1')
    expect(useKanbanColumns().closed.value).toEqual([])

    localStorage.setItem(KEY, '["DONE"]')
    expect(useKanbanColumns().closed.value).toEqual(['DONE'])
  })

  it('never closes the last open column', () => {
    const columns = useKanbanColumns()
    for (const status of ['OPEN', 'IN_PROGRESS', 'REVIEW', 'DONE'] as const) {
      columns.close(status)
    }

    expect(columns.canClose.value).toBe(false)
    expect(columns.isClosed('DONE')).toBe(false)
  })

  it('reports for the help that a column was closed or opened', () => {
    const done: string[] = []
    const listen = (event: Event) => done.push(JSON.stringify((event as CustomEvent).detail))
    window.addEventListener('help:done', listen)
    const columns = useKanbanColumns()
    columns.open('IDEA')
    columns.open('IDEA')
    columns.close('IDEA')
    window.removeEventListener('help:done', listen)

    expect(done).toHaveLength(2)
    expect(done[0]).toContain('kanban.column')
  })

  it.each(['not json', '{}', '["IDEA","PLANNED","OPEN","IN_PROGRESS","REVIEW","DONE"]'])('uses the default for %s', (stored) => {
    localStorage.setItem(KEY, stored)
    expect(useKanbanColumns().closed.value).toEqual(['IDEA', 'PLANNED'])
  })
})
