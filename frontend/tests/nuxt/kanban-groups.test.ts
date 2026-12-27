import { beforeEach, describe, expect, it } from 'vitest'
import { useKanbanGroups } from '~/composables/useKanbanGroups'

describe('useKanbanGroups', () => {
  beforeEach(() => localStorage.clear())

  it('groups by default, opens the first todo of every column, and remembers only the grouping', async () => {
    const groups = useKanbanGroups()
    expect(groups.grouped.value).toBe(true)
    expect([groups.isOpen('OPEN', '1', 0), groups.isOpen('OPEN', '2', 1)]).toEqual([true, false])

    groups.setGrouped(false)
    groups.toggle('OPEN', '2', true)
    await nextTick()
    expect(useKanbanGroups().grouped.value).toBe(false)
    expect(useKanbanGroups().isOpen('OPEN', '2', 1)).toBe(false)
  })

  it('what was toggled wins over the first one, per column', () => {
    const groups = useKanbanGroups()
    groups.toggle('OPEN', '1', false)
    groups.toggle('REVIEW', '2', true)

    expect(groups.isOpen('OPEN', '1', 0)).toBe(false)
    expect(groups.isOpen('REVIEW', '1', 0)).toBe(true)
    expect(groups.isOpen('OPEN', '2', 1)).toBe(false)
    expect(groups.openedIn('REVIEW')).toEqual(['2'])
    expect(groups.openedIn('OPEN')).toEqual([])
  })

  it('expands and collapses all, and a row can still be toggled after that', () => {
    const groups = useKanbanGroups()
    groups.toggle('OPEN', '1', false)
    groups.setAll(true)
    expect(groups.isOpen('OPEN', '1', 0)).toBe(true)
    expect(groups.isOpen('OPEN', '9', 8)).toBe(true)

    groups.setAll(false)
    groups.toggle('OPEN', '9', true)
    expect([groups.isOpen('OPEN', '1', 0), groups.isOpen('OPEN', '9', 8)]).toEqual([false, true])
  })
})
