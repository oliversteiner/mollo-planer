/**
 * The menu as data (Auftrag 154 B). The app registers sections with entries (composables/useMenu.ts), the shell draws
 * them. Texts are keys of the language files, except where the text is data itself (the name of a project).
 */
export interface MenuEntry {
  key: string
  /** Key of the language files. */
  label?: string
  /** The text itself, for entries that come from the database. */
  text?: string
  /** Font Awesome name, for example "gauge-high"; may come from the database. */
  icon?: string | null
  /** Shown when there is no (valid) icon. */
  fallbackIcon?: string
  /** Where the entry leads; an entry without it does something (`run`). */
  to?: string
  run?: () => void | Promise<void>
  /** Only this exact path counts as the current page (not its sub pages). */
  exact?: boolean
  /** The system right that opens it (the one of its route), null or none: for everybody. */
  right?: string | null
  /** For what a right does not say, for example only when there is something in the trash. */
  visible?: () => boolean
  /** A number as a pill after the label; 0: no pill. */
  count?: number
  /** The name with the count for screen readers (key of the language files, gets `count`). */
  countLabel?: string
}

export interface MenuSection {
  key: string
  /** Name of the section: heading or name for screen readers (key of the language files). */
  label: string
  /** Sections stand in this order, the lowest first. */
  order: number
  /**
   * plain: links without a visible heading. folded: closed under its heading, gone when it has no entries.
   * list: a heading and a list that scrolls by itself, for entries that can be many.
   */
  look: 'plain' | 'folded' | 'list'
  entries: MenuEntry[]
  /** The sentence of a list without entries (key of the language files); none while it still loads. */
  empty?: string | null
}

/** Without the right the entry is not there, also not greyed out. */
export function visibleEntries(entries: readonly MenuEntry[], can: (right: string) => boolean): MenuEntry[] {
  return entries.filter(entry => (entry.right == null || can(entry.right)) && (entry.visible?.() ?? true))
}

/** What the shell draws: sections in their order with the entries the person may open; an empty folded section is gone. */
export function visibleSections(sections: readonly MenuSection[], can: (right: string) => boolean): MenuSection[] {
  return [...sections]
    .sort((a, b) => a.order - b.order)
    .map(section => ({ ...section, entries: visibleEntries(section.entries, can) }))
    .filter(section => section.look !== 'folded' || section.entries.length > 0)
}
