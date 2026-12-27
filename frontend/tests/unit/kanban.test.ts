import { describe, expect, it } from 'vitest'
import { fillRows, findCard, firstOf, firstPlace, isUnloaded, milestoneName, moveCard, placeArguments, placeAt } from '../../app/utils/kanban'

const cards = (status: string, ...ids: string[]) => ids.map(id => ({ id, status, todo: { id: 't1' } }))
const board = () => [
  { status: 'IDEA', total: 5, scopeTotal: 7, tasks: null, todoTotal: 0, todos: [] },
  { status: 'OPEN', total: 40, scopeTotal: 40, tasks: cards('OPEN', '1', '2', '3'), todoTotal: 0, todos: [] },
  { status: 'REVIEW', total: 1, scopeTotal: 1, tasks: cards('REVIEW', '4'), todoTotal: 0, todos: [] },
  { status: 'DONE', total: 2, scopeTotal: 2, tasks: cards('DONE', '5', '6'), todoTotal: 0, todos: [] }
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

describe('a grouped board', () => {
  const card = (id: string, todo: string, status: string) => ({ id, status, todo: { id: todo } })
  const order = ['a', 'b', 'c']
  const newRow = (id: string) => ({ row: { id }, isBefore: (other: string) => order.indexOf(id) < order.indexOf(other) })
  const grouped = () => [
    { status: 'OPEN', total: 4, scopeTotal: 4, tasks: null, todoTotal: 3, todos: [
      { todo: { id: 'a' }, total: 1, tasks: [card('1', 'a', 'OPEN')] },
      { todo: { id: 'b' }, total: 2, tasks: [card('2', 'b', 'OPEN'), card('3', 'b', 'OPEN')] },
      { todo: { id: 'c' }, total: 1, tasks: null }
    ] },
    { status: 'REVIEW', total: 2, scopeTotal: 2, tasks: null, todoTotal: 2, todos: [
      { todo: { id: 'a' }, total: 1, tasks: [card('5', 'a', 'REVIEW')] },
      { todo: { id: 'c' }, total: 1, tasks: null }
    ] },
    { status: 'DONE', total: 1, scopeTotal: 1, tasks: [card('6', 'b', 'DONE')], todoTotal: 0, todos: [] }
  ]
  const shape = (columns: ReturnType<typeof grouped>) => columns.map(column => column.tasks?.map(task => task.id) ?? column.todos.map(row => [row.todo.id, row.total, row.tasks?.map(task => task.id) ?? null]))

  it('takes the neighbours from the same todo only', () => {
    expect(findCard(grouped(), '2')).toMatchObject({ above: null, below: { id: '3' } })
    expect(firstPlace(grouped()[1]!, card('1', 'a', 'OPEN'))).toEqual({ before: '5' })
    expect(firstPlace(grouped()[1]!, card('2', 'b', 'OPEN'))).toBe('first')
  })

  it('moves into the row of the own todo; an empty row disappears', () => {
    const moved = moveCard(grouped(), '1', 'REVIEW', { after: '5' }, newRow)

    expect(shape(moved)[0]).toEqual([['b', 2, ['2', '3']], ['c', 1, null]])
    expect(shape(moved)[1]).toEqual([['a', 2, ['5', '1']], ['c', 1, null]])
    expect(moved.map(column => column.todoTotal)).toEqual([2, 2, 0])
  })

  it('adds the row in the order of the project, also for a card from «Done»', () => {
    expect(shape(moveCard(grouped(), '2', 'REVIEW', 'first', newRow))[1]).toEqual([['a', 1, ['5']], ['b', 1, ['2']], ['c', 1, null]])
    expect(shape(moveCard(grouped(), '6', 'REVIEW', 'first', newRow))[1]).toEqual([['a', 1, ['5']], ['b', 1, ['6']], ['c', 1, null]])
  })

  it('moves within a todo and into «Done»', () => {
    expect(shape(moveCard(grouped(), '2', 'OPEN', { after: '3' }, newRow))[0]).toEqual([['a', 1, ['1']], ['b', 2, ['3', '2']], ['c', 1, null]])
    expect(shape(moveCard(grouped(), '2', 'DONE', 'first', newRow)).at(-1)).toEqual(['2', '6'])
  })

  it('fills only rows without cards while the board stands still', () => {
    const loaded = grouped()
    loaded[0]!.todos = [{ todo: { id: 'a' }, total: 0, tasks: [] }, { todo: { id: 'c' }, total: 1, tasks: [card('4', 'c', 'OPEN')] }]

    expect(shape(fillRows(grouped(), loaded))[0]).toEqual([['a', 1, ['1']], ['b', 2, ['2', '3']], ['c', 1, ['4']]])
  })

  it('knows a column that was just opened', () => {
    expect(isUnloaded({ status: 'IDEA', total: 5, scopeTotal: 5, tasks: null, todoTotal: 0, todos: [] })).toBe(true)
    expect(grouped().some(column => isUnloaded(column))).toBe(false)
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
