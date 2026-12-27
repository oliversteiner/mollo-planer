import { describe, expect, it } from 'vitest'
import { findCard, firstOf, milestoneName, moveCard, placeArguments, placeAt } from '../../app/utils/kanban'

const cards = (status: string, ...ids: string[]) => ids.map(id => ({ id, status }))
const board = () => [
  { status: 'IDEA', total: 5, scopeTotal: 7, tasks: null },
  { status: 'OPEN', total: 40, scopeTotal: 40, tasks: cards('OPEN', '1', '2', '3') },
  { status: 'REVIEW', total: 1, scopeTotal: 1, tasks: cards('REVIEW', '4') },
  { status: 'DONE', total: 2, scopeTotal: 2, tasks: cards('DONE', '5', '6') }
]
const ids = (columns: ReturnType<typeof board>) => columns.map(column => column.tasks?.map(task => task.id) ?? null)

describe('placeAt', () => {
  it('is directly after the visible card above, at the top before the one below', () => {
    expect(placeAt(['1', '2', '3'], '9', 0)).toEqual({ before: '1' })
    expect(placeAt(['1', '2', '3'], '9', 1)).toEqual({ after: '1' })
    expect(placeAt(['1', '2', '3'], '9', 3)).toEqual({ after: '3' })
    expect(placeAt([], '9', 0)).toBe('first')
  })

  it('counts without the card itself, and is null where it lies already', () => {
    expect(placeAt(['1', '2', '3'], '1', 2)).toEqual({ after: '3' })
    expect(placeAt(['1', '2', '3'], '3', 0)).toEqual({ before: '1' })
    expect(placeAt(['1', '2', '3'], '2', 1)).toBeNull()
    expect(placeAt(['1'], '1', 0)).toBeNull()
  })
})

describe('placeArguments', () => {
  it('names one neighbour; the task itself means the first place of its todo', () => {
    expect(placeArguments('9', { after: '1' })).toEqual({ afterTaskId: '1' })
    expect(placeArguments('9', { before: '1' })).toEqual({ beforeTaskId: '1' })
    expect(placeArguments('9', 'first')).toEqual({ afterTaskId: '9' })
  })
})

describe('firstOf', () => {
  it('is before the first other card', () => {
    expect(firstOf([{ id: '1' }, { id: '2' }], '1')).toEqual({ before: '2' })
    expect(firstOf([], '1')).toBe('first')
  })
})

describe('moveCard', () => {
  it('moves beside the neighbour and moves the numbers with it', () => {
    const moved = moveCard(board(), '2', 'REVIEW', { after: '4' })

    expect(ids(moved)).toEqual([null, ['1', '3'], ['4', '2'], ['5', '6']])
    expect(moved.map(column => column.total)).toEqual([5, 39, 2, 2])
    expect(moved[2]?.tasks?.[1]?.status).toBe('REVIEW')
  })

  it('moves within a column without changing the numbers', () => {
    const moved = moveCard(board(), '3', 'OPEN', { before: '1' })

    expect(ids(moved)[1]).toEqual(['3', '1', '2'])
    expect(moved.map(column => column.total)).toEqual([5, 40, 1, 2])
  })

  it('puts a card on top of «Done» whatever the neighbour, and first when the neighbour is gone', () => {
    expect(ids(moveCard(board(), '1', 'DONE', { after: '6' }))[3]).toEqual(['1', '5', '6'])
    expect(ids(moveCard(board(), '1', 'REVIEW', { after: '99' }))[2]).toEqual(['1', '4'])
  })

  it('only counts in a column whose cards are not loaded, and leaves the given columns alone', () => {
    const columns = board()
    const moved = moveCard(columns, '1', 'IDEA', 'first')

    expect(ids(moved)).toEqual([null, ['2', '3'], ['4'], ['5', '6']])
    expect(moved[0]).toMatchObject({ total: 6, scopeTotal: 8 })
    expect(ids(columns)).toEqual(ids(board()))
    expect(ids(moveCard(columns, '99', 'DONE', 'first'))).toEqual(ids(board()))
  })
})

describe('findCard', () => {
  it('knows the visible neighbours', () => {
    expect(findCard(board(), '2')).toMatchObject({ status: 'OPEN', above: { id: '1' }, below: { id: '3' } })
    expect(findCard(board(), '1')).toMatchObject({ above: null })
    expect(findCard(board(), '99')).toBeNull()
  })
})

describe('milestoneName', () => {
  it('puts the version in front unless the title starts with it', () => {
    expect(milestoneName({ title: 'Personal dashboard', release: { version: '2.1' } })).toBe('2.1 Personal dashboard')
    expect(milestoneName({ title: '2.1 · Personal dashboard', release: { version: '2.1' } })).toBe('2.1 · Personal dashboard')
    expect(milestoneName({ title: 'Backlog', release: null })).toBe('Backlog')
  })
})
