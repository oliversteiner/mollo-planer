/** Order of the children in „with 2 milestones, 3 todos, 12 tasks“: from the top down. */
const ORDER = ['PROJECT', 'MILESTONE', 'TODO', 'TASK', 'COMMENT', 'DOCUMENT', 'IDEA'] as const

export type TrashType = typeof ORDER[number]

/**
 * What went with a deletion, as one list: „2 todos, 12 tasks“. `name`
 * gives the words for one type and count (the i18n plural). Empty when
 * nothing went with it.
 */
export function trashSummary(counts: readonly { type: TrashType, count: number }[], name: (type: TrashType, count: number) => string): string {
  return [...counts]
    .filter(entry => entry.count > 0)
    .sort((a, b) => ORDER.indexOf(a.type) - ORDER.indexOf(b.type))
    .map(entry => name(entry.type, entry.count))
    .join(', ')
}

/**
 * Apollo identifies objects by type and id. The id of a trash entry is the
 * id of its element, which a task and a comment can share; one entry per
 * deletion, so the deletion is its key.
 */
export const trashTypePolicies = {
  TrashItem: { keyFields: ['deletionId'] }
}
