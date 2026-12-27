/**
 * The board on the page (docs/ux-kanban.md, Auftrag 144): plain functions on its columns. The page knows only a part of
 * a column (filter, scope, not everything loaded), so a place is always given by a visible neighbour, never by a
 * number. The server finds the real place (backend: KanbanOrdering::moveBeside).
 */
export interface BoardCard {
  id: string
  status: string
}

export interface BoardColumn<T extends BoardCard = BoardCard> {
  status: string
  /** Tasks that match scope and filter, not only the loaded ones. */
  total: number
  scopeTotal: number
  /** null: the cards are not loaded (closed column). */
  tasks?: T[] | null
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

/** The card, its column and its visible neighbours; null if it is not loaded. */
export function findCard<T extends BoardCard>(columns: readonly BoardColumn<T>[], taskId: string): { card: T, status: string, above: T | null, below: T | null } | null {
  for (const column of columns) {
    const list = column.tasks ?? []
    const index = list.findIndex(card => card.id === taskId)

    if (index !== -1) {
      return { card: list[index]!, status: column.status, above: list[index - 1] ?? null, below: list[index + 1] ?? null }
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

/** The board as it looks right after a move, before the server has answered. The given columns stay as they are. */
export function moveCard<T extends BoardCard, C extends BoardColumn<T>>(columns: readonly C[], taskId: string, status: string, place: Place): C[] {
  const found = findCard<T>(columns, taskId)

  if (!found) {
    return [...columns]
  }
  const card = { ...found.card, status }

  return columns.map((column) => {
    const change = Number(column.status === status) - Number(column.status === found.status)
    const rest = column.tasks?.filter(other => other.id !== taskId) ?? null

    return {
      ...column,
      total: column.total + change,
      scopeTotal: column.scopeTotal + change,
      tasks: rest && column.status === status ? insert(rest, card, status === BY_DATE ? 'first' : place) : rest
    }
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
