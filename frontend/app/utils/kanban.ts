/**
 * The board on the page (docs/ux-kanban.md, Auftrag 144): plain functions on its columns. The page knows only a part of
 * a column (filter, scope, not everything loaded), so a place is always given by a visible neighbour, never by a
 * number. The server finds the real place (backend: KanbanOrdering::moveBeside).
 */
export interface BoardCard {
  id: string
  status: string
  todo: { id: string }
}

/** The row of a todo in a column, with its cards below it. */
export interface BoardRow<T extends BoardCard = BoardCard> {
  todo: { id: string }
  total: number
  /** null: not loaded, because the row was closed. */
  tasks?: T[] | null
}

export interface BoardColumn<T extends BoardCard = BoardCard> {
  status: string
  /** Tasks that match scope and filter, not only the loaded ones. */
  total: number
  scopeTotal: number
  /** The cards in one list («Done», or not grouped); null: they are in the rows, or not loaded (closed column). */
  tasks?: T[] | null
  /** How many todos have cards here; `todos` can be fewer. */
  todoTotal: number
  todos: BoardRow<T>[]
}

/** Where a card goes: beside a visible card, or in the first place of its own todo in that column. */
export type Place = { after: string } | { before: string } | 'first'

/** «Done» is in the order of finishing, newest first: nobody chooses a place there. */
export const BY_DATE = 'DONE'

/** The arguments of moveTask. The task as its own neighbour means «no neighbour»: the server takes the first place of its todo. */
export function placeArguments(taskId: string, place: Place): { afterTaskId?: string, beforeTaskId?: string } {
  if (place === 'first') {
    return { afterTaskId: taskId }
  }

  return 'after' in place ? { afterTaskId: place.after } : { beforeTaskId: place.before }
}

/** The first place of a list as the page shows it. */
export function firstOf(cards: readonly { id: string }[], taskId: string): Place {
  const first = cards.find(card => card.id !== taskId)

  return first ? { before: first.id } : 'first'
}

/**
 * The place for a card dropped at `index` of the visible list, counted without the card itself. Directly after the
 * visible card above, or before the one below at the top. null: it lies there already.
 */
export function placeAt(ids: readonly string[], taskId: string, index: number): Place | null {
  const others = ids.filter(id => id !== taskId)

  if (ids.includes(taskId) && ids.indexOf(taskId) === index) {
    return null
  }
  const above = others[index - 1]
  const below = others[index]

  return above !== undefined ? { after: above } : below !== undefined ? { before: below } : 'first'
}

/** The lists of cards of a column: one, or one per todo. */
export function listsOf<T extends BoardCard>(column: BoardColumn<T>): T[][] {
  return column.tasks ? [column.tasks] : column.todos.flatMap(row => (row.tasks ? [row.tasks] : []))
}

/** Is the column open but without what it should show? A closed column comes with its number only. */
export function isUnloaded(column: BoardColumn): boolean {
  return !column.tasks && column.todos.length === 0 && column.total > 0
}

/** The first visible place for a card in another column: of its own todo, where the column is grouped. */
export function firstPlace<T extends BoardCard>(column: BoardColumn<T>, card: T): Place {
  return firstOf(column.tasks ?? column.todos.find(row => row.todo.id === card.todo.id)?.tasks ?? [], card.id)
}

/** The card, its column and its visible neighbours in the same list; null if it is not loaded. */
export function findCard<T extends BoardCard>(columns: readonly BoardColumn<T>[], taskId: string): { card: T, status: string, above: T | null, below: T | null } | null {
  for (const column of columns) {
    for (const list of listsOf(column)) {
      const index = list.findIndex(card => card.id === taskId)

      if (index !== -1) {
        return { card: list[index]!, status: column.status, above: list[index - 1] ?? null, below: list[index + 1] ?? null }
      }
    }
  }

  return null
}

function insert<T extends BoardCard>(list: readonly T[], card: T, place: Place): T[] {
  const others = list.filter(other => other.id !== card.id)
  const neighbour = place === 'first' ? -1 : others.findIndex(other => other.id === ('after' in place ? place.after : place.before))
  const index = neighbour === -1 ? 0 : place !== 'first' && 'after' in place ? neighbour + 1 : neighbour

  return [...others.slice(0, index), card, ...others.slice(index)]
}

/** What the board needs to add a row for a todo that had no card in a column yet. */
export interface NewRow<R> {
  row: R
  /** Is this todo before the other one in the order of the project? */
  isBefore: (otherTodoId: string) => boolean
}

/**
 * The board as it looks right after a move, before the server has answered. The given columns stay as they are. A card
 * keeps its todo, so in a grouped column it goes into the row of that todo, which appears if there is none.
 */
export function moveCard<T extends BoardCard, C extends BoardColumn<T>>(
  columns: readonly C[],
  taskId: string,
  status: string,
  place: Place,
  newRow: (todoId: string) => NewRow<C['todos'][number]['todo']> | null = () => null
): C[] {
  const found = findCard<T>(columns, taskId)

  if (!found) {
    return [...columns]
  }
  const card = { ...found.card, status }
  const todoId = card.todo.id

  return columns.map((column) => {
    const change = Number(column.status === status) - Number(column.status === found.status)
    const arrives = column.status === status
    const without = (list?: T[] | null) => list?.filter(other => other.id !== taskId) ?? null
    const flat = without(column.tasks)
    let rows: BoardRow<T>[] = column.todos

    if (!flat && (arrives || column.status === found.status)) {
      rows = rows
        .map((row) => {
          const tasks = without(row.tasks)

          return row.todo.id === todoId
            ? { ...row, total: row.total + change, tasks: tasks && arrives ? insert(tasks, card, place) : tasks }
            : row
        })
        .filter(row => row.total > 0)

      const added = arrives && !isUnloaded(column) && !rows.some(row => row.todo.id === todoId) ? newRow(todoId) : null
      if (added) {
        const next = rows.findIndex(row => added.isBefore(row.todo.id))
        rows = rows.toSpliced(next === -1 ? rows.length : next, 0, { todo: added.row, total: 1, tasks: [card] })
      }
    }

    return {
      ...column,
      total: column.total + change,
      scopeTotal: column.scopeTotal + change,
      tasks: flat && arrives ? insert(flat, card, status === BY_DATE ? 'first' : place) : flat,
      todos: rows,
      todoTotal: column.todoTotal + rows.length - column.todos.length
    }
  })
}

/** While a card is dragged the board stands still; only rows that were opened meanwhile get their cards. */
export function fillRows<T extends BoardCard, C extends BoardColumn<T>>(shown: readonly C[], loaded: readonly BoardColumn<T>[]): C[] {
  return shown.map((column) => {
    const fresh = loaded.find(other => other.status === column.status)?.todos ?? []

    return { ...column, todos: column.todos.map(row => (row.tasks ? row : { ...row, tasks: fresh.find(other => other.todo.id === row.todo.id)?.tasks ?? null })) }
  })
}

interface MilestoneName {
  title: string
  release?: { version: string } | null
}

/** «2.1 Personal dashboard»; many titles start with the version already. */
export function milestoneName(milestone: MilestoneName): string {
  const version = milestone.release?.version

  return version && !milestone.title.startsWith(version) ? `${version} ${milestone.title}` : milestone.title
}
