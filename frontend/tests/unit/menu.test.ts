import { describe, expect, it } from 'vitest'
import type { MenuEntry, MenuSection } from '../../layers/core/app/utils/menu'
import { visibleEntries, visibleSections } from '../../layers/core/app/utils/menu'

const entry = (key: string, more: Partial<MenuEntry> = {}): MenuEntry => ({ key, label: key, to: `/${key}`, ...more })
const section = (key: string, order: number, entries: MenuEntry[], look: MenuSection['look'] = 'folded'): MenuSection => ({ key, label: key, order, look, entries })
const keys = (items: readonly { key: string }[]) => items.map(item => item.key)

describe('the registered menu (Auftrag 154 B)', () => {
  it('puts the sections in their order and leaves the order of the entries alone', () => {
    const sections = visibleSections([section('late', 30, [entry('b'), entry('a')]), section('early', 10, [entry('c')])], () => true)

    expect(keys(sections)).toEqual(['early', 'late'])
    expect(keys(sections[1]!.entries)).toEqual(['b', 'a'])
  })

  it('leaves out an entry without its right, it is not greyed out', () => {
    const entries = [entry('free'), entry('open', { right: null }), entry('users', { right: 'USERS_MANAGE' }), entry('ideas', { right: 'IDEAS_CREATE' })]

    expect(keys(visibleEntries(entries, right => right === 'IDEAS_CREATE'))).toEqual(['free', 'open', 'ideas'])
  })

  it('asks visible() each time, and a right is needed all the same', () => {
    let trash = 0
    const entries = [entry('trash', { visible: () => trash > 0 }), entry('locked', { right: 'X', visible: () => true })]

    expect(keys(visibleEntries(entries, () => false))).toEqual([])
    trash = 1
    expect(keys(visibleEntries(entries, () => false))).toEqual(['trash'])
  })

  it('drops a folded section without entries, but keeps an empty list with its sentence', () => {
    const sections = visibleSections([
      section('billing', 10, [entry('invoices', { right: 'BILLING_MANAGE' })]),
      { ...section('projects', 20, [], 'list'), empty: 'projects.none' }
    ], () => false)

    expect(keys(sections)).toEqual(['projects'])
    expect(sections[0]!.empty).toBe('projects.none')
  })

  it('does not change what was registered', () => {
    const registered = [section('b', 20, [entry('x', { right: 'X' })]), section('a', 10, [])]
    visibleSections(registered, () => false)

    expect(keys(registered)).toEqual(['b', 'a'])
    expect(registered[0]!.entries).toHaveLength(1)
  })
})
