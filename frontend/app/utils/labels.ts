import type { LabelColor } from '~/graphql/generated/graphql'

export const LABEL_COLORS: LabelColor[] = ['GRAY', 'RED', 'ORANGE', 'YELLOW', 'GREEN', 'CYAN', 'BLUE', 'INDIGO', 'PURPLE', 'PINK']

/** The languages a label has a name in. */
export const LABEL_LOCALES = ['DE', 'EN'] as const
export type LabelLocale = (typeof LABEL_LOCALES)[number]

/** At most this many labels in a project or a template. */
export const MAX_LABELS = 30

/** A label in the editor: the key of one that exists (it never changes), a name per language. */
export interface LabelRow {
  uid: number
  key?: string
  /** The key a person typed for a new label; undefined while they left it to the suggestion. */
  keyDraft?: string
  names: Record<LabelLocale, string>
  category: string
  color: LabelColor
  /** Tasks that carry the label (not for a new one). */
  taskCount?: number
}

/** What the server sends about a label. */
export interface LabelSource {
  key: string
  names: readonly { locale: string, name: string }[]
  category?: string | null
  color: string
  taskCount?: number | null
}

export interface LabelInput {
  key?: string
  names: { locale: LabelLocale, name: string }[]
  category: string | null
  color: LabelColor
}

let nextUid = 0

export function rowFromLabel(label: LabelSource): LabelRow {
  const names: Record<LabelLocale, string> = { DE: '', EN: '' }

  for (const { locale, name } of label.names) {
    if (locale === 'DE' || locale === 'EN') {
      names[locale] = name
    }
  }

  return { uid: nextUid++, key: label.key, names, category: label.category ?? '', color: label.color as LabelColor, taskCount: label.taskCount ?? undefined }
}

/** A new label gets the first colour no label has yet (grey last). */
export function freeColor(rows: readonly LabelRow[]): LabelColor {
  const used = new Set(rows.map(row => row.color))
  const order = [...LABEL_COLORS.slice(1), LABEL_COLORS[0]!]

  return order.find(color => !used.has(color)) ?? order[rows.length % order.length]!
}

/** An empty row for a new label, in the category of the one above. */
export function newRow(rows: readonly LabelRow[]): LabelRow {
  return { uid: nextUid++, names: { DE: '', EN: '' }, category: rows.at(-1)?.category ?? '', color: freeColor(rows) }
}

/** At most this many characters in a key; what it may contain: a-z, 0-9, _ and -. */
export const MAX_KEY_LENGTH = 40

/** A key from a name, like the server makes it: a-z, 0-9 and _, at most 40 characters. */
export function slugKey(name: string): string {
  return name
    .replace(/ß/g, 'ss')
    .normalize('NFD')
    .replace(/[\u0300-\u036f]/g, '')
    .toLowerCase()
    .replace(/[^a-z0-9]+/g, '_')
    .replace(/^_+|_+$/g, '')
    .slice(0, MAX_KEY_LENGTH)
}

/** The key a new label gets without a typed one: from the English name, else from the name in the required language, else from any. */
export function suggestedKey(row: LabelRow, required: LabelLocale): string {
  return slugKey(row.names.EN.trim() || row.names[required].trim() || row.names.DE.trim())
}

/** The key the editor shows: the fixed one, the typed one, or the suggestion. */
export function shownKey(row: LabelRow, required: LabelLocale): string {
  return row.key ?? row.keyDraft ?? suggestedKey(row, required)
}

/** The input of the mutations: the key of a label that exists or one that was typed, only the names that are filled in. */
export function labelInputs(rows: readonly LabelRow[]): LabelInput[] {
  return rows.map(row => ({
    ...(row.key ? { key: row.key } : row.keyDraft?.trim() ? { key: row.keyDraft.trim() } : {}),
    names: LABEL_LOCALES.map(locale => ({ locale, name: row.names[locale].trim() })).filter(entry => entry.name !== ''),
    category: row.category.trim() || null,
    color: row.color
  }))
}

/** What a key may look like (like the server). */
const KEY_PATTERN = /^[a-z0-9_-]{1,40}$/

export type LabelField = 'key' | LabelLocale

export interface LabelProblem {
  kind: 'keyMissing' | 'keyInvalid' | 'keyTwice' | 'nameTwice'
  /** The rows (uid) and the field that are marked. */
  uids: number[]
  field: LabelField
  /** Row number of the first one, from 1. */
  number: number
  value: string
}

/**
 * What the editor can tell before saving (Auftrag 129): a label needs a key or a name to make one from, a typed
 * key has the right characters, and neither a key nor a name of one language stands twice. A suggested key that
 * is taken is no problem: the server numbers it.
 */
export function labelProblems(rows: readonly LabelRow[], required: LabelLocale): LabelProblem[] {
  const problems: LabelProblem[] = []
  const seen = new Map<string, LabelProblem>()

  function once(kind: 'keyTwice' | 'nameTwice', field: LabelField, value: string, row: LabelRow, number: number): void {
    const id = `${field}:${value.toLowerCase()}`
    const first = seen.get(id)

    if (!first) {
      seen.set(id, { kind, field, value, number, uids: [row.uid] })
      return
    }
    if (first.uids.length === 1) {
      problems.push(first)
    }
    first.uids.push(row.uid)
  }

  rows.forEach((row, index) => {
    const number = index + 1
    const typed = row.key ?? row.keyDraft?.trim()

    if (!row.key) {
      const key = typed || suggestedKey(row, required)
      const named = LABEL_LOCALES.some(locale => row.names[locale].trim() !== '')

      if (typed && !KEY_PATTERN.test(typed)) {
        problems.push({ kind: 'keyInvalid', field: 'key', value: typed, number, uids: [row.uid] })
      } else if (!key && !named) {
        problems.push({ kind: 'keyMissing', field: 'key', value: '', number, uids: [row.uid] })
      }
    }
    if (typed) {
      once('keyTwice', 'key', typed, row, number)
    }
    for (const locale of LABEL_LOCALES) {
      const name = row.names[locale].trim()

      if (name) {
        once('nameTwice', locale, name, row, number)
      }
    }
  })

  return problems
}

/** The labels that exist and are no longer in the list, and the tasks that lose them. */
export function removedLabels(original: readonly { key: string, taskCount?: number | null }[], rows: readonly LabelRow[]): { count: number, tasks: number } {
  const kept = new Set(rows.map(row => row.key).filter(Boolean))
  const gone = original.filter(label => !kept.has(label.key))

  return { count: gone.length, tasks: gone.reduce((sum, label) => sum + (label.taskCount ?? 0), 0) }
}

/**
 * What taking over the labels of a template does in a project (docs/auftrag-m3.md 3.3):
 * REPLACE updates labels with the same key, adds the others, keeps labels that tasks carry
 * and that the template lacks (at the end) and deletes the rest; APPEND adds what is missing.
 */
export function templateLabelsPlan(
  project: readonly { key: string, taskCount?: number | null }[],
  template: readonly { key: string }[],
  mode: 'REPLACE' | 'APPEND'
): { added: number, updated: number, kept: number, removed: number, total: number } {
  const have = new Set(project.map(label => label.key))
  const wanted = new Set(template.map(label => label.key))
  const added = template.filter(label => !have.has(label.key)).length

  if (mode === 'APPEND') {
    return { added, updated: 0, kept: project.length, removed: 0, total: project.length + added }
  }

  const missing = project.filter(label => !wanted.has(label.key))
  const kept = missing.filter(label => (label.taskCount ?? 0) > 0).length

  return { added, updated: template.length - added, kept, removed: missing.length - kept, total: template.length + kept }
}

/**
 * What deleting labels does, in the singular or plural of each number: "1 Label wird gelöscht und von 3 Tasks entfernt."
 * `t` takes a key and the number it counts.
 */
export function removalText(t: (key: string, count: number) => string, removed: { count: number, tasks: number }): string {
  if (removed.count === 0) {
    return t('labels.removeNone', 0)
  }

  return `${[t('labels.removeLabels', removed.count), removed.tasks > 0 ? t('labels.removeFromTasks', removed.tasks) : ''].filter(Boolean).join(' ')}.`
}

/** "2 Milestones, 4 ToDos, 7 Tasks" of an outline, with the singular where it is one. */
export function outlineSize(outline: readonly { todos: readonly { tasks: readonly unknown[] }[] }[], t: (key: string, count: number) => string): string {
  const todos = outline.flatMap(milestone => milestone.todos)
  const tasks = todos.reduce((sum, todo) => sum + todo.tasks.length, 0)

  return [t('templates.sizeMilestones', outline.length), t('templates.sizeTodos', todos.length), t('templates.sizeTasks', tasks)].join(', ')
}

/** The name of a label of a template in the language of the project, else in the language of the template. */
export function nameFallbacks(labels: readonly { names: readonly { locale: string }[] }[], projectLocale: string): number {
  return labels.filter(label => label.names.length > 0 && !label.names.some(entry => entry.locale === projectLocale)).length
}
