import { matchesSearch, normalizeText } from './text-search'

/**
 * One entry of the command palette (docs/zen-modus.md §4.4). `right` is a system right (viewerRights, for example
 * USERS_MANAGE); an entry without it is for everybody. `visible` is for what only the page knows (a right in the
 * project, an archived project): the page gives a function that is true when the entry may show.
 */
export interface Command {
  id: string
  label: string
  icon?: string
  right?: string | null
  visible?: () => boolean
  /** Words besides the label that find the entry */
  keywords?: readonly string[]
  /** The heading it stands under: one of the palette (`hit`, `action`, `page`) or one the app has registered. */
  group: string
  /** Hits of the search by reference (Auftrag 127): the reference at the right, a second line, a note */
  ref?: string
  detail?: string
  note?: string
  /** Anchor of the help (`data-help`). */
  help?: string
  run: () => void | Promise<void>
}

/** A heading of the palette. */
export interface CommandGroup {
  key: string
  /** Key of the language files. */
  label: string
  /** The groups stand in this order, the lowest first. */
  order: number
}

/** The groups every app has; the app may add its own (registerCommandGroup). */
export const COMMAND_GROUPS: readonly CommandGroup[] = [
  { key: 'hit', label: 'command.group.hit', order: 10 },
  { key: 'action', label: 'command.group.action', order: 20 },
  { key: 'page', label: 'command.group.page', order: 30 }
]

/** Without the right the entry is not there, also not greyed out. */
export function visibleCommands(commands: readonly Command[], can: (right: string) => boolean): Command[] {
  return commands.filter(command => (command.right == null || can(command.right)) && (command.visible?.() ?? true))
}

export function filterCommands(commands: readonly Command[], query: string): Command[] {
  return commands.filter(command => matchesSearch(query, [command.label, ...(command.keywords ?? [])]))
}

/** The words that bring the zen entries to the top: from two letters of "zen", "ruhig", "calm", "stimmung" or "mood". */
export function isZenQuery(query: string): boolean {
  const word = normalizeText(query).trim()

  return word.length >= 2 && ['zen', 'ruhig', 'calm', 'stimmung', 'mood'].some(candidate => candidate.startsWith(word))
}

/** The entries by their ids first, in the order given; the rest stays as it was. */
export function withFirst<T extends { id: string }>(items: readonly T[], ids: readonly string[]): T[] {
  const first = ids.flatMap(id => items.filter(item => item.id === id))

  return [...first, ...items.filter(item => !ids.includes(item.id))]
}
