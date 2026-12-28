import areas from '~/data/manual-areas.json'

const languages = import.meta.glob<ManualChapter[]>('../data/manual/*.json', { eager: true, import: 'default' })

/**
 * The chapters of the manual for the help in the app (Auftrag 54), made by scripts/manual.mjs from handbuch/. One list
 * per language; the app shows the one of its language, without one the English.
 */
export interface ManualStep {
  doc: Record<string, unknown>
  images: { src: string, alt: string }[]
}

export interface ManualChapter {
  id: string
  title: string
  /** An appendix (Auftrag 66 B) has free headings in `body` and none of the fixed sections. */
  type: 'chapter' | 'appendix'
  body: Record<string, unknown> | null
  area: string
  scope: 'core' | 'app'
  right: string
  pages: string[]
  tools: string[]
  commands: string[]
  since: string
  purpose: Record<string, unknown> | null
  steps: ManualStep[]
  notes: Record<string, unknown> | null
  prompts: string[]
  /** The language has no such chapter yet: this is the English one. */
  missing?: true
}

/** Areas in the order of the overview, from handbuch/config.mjs (the appendix last). */
export const MANUAL_AREAS: readonly string[] = areas

export function manualChapters(language: string): ManualChapter[] {
  return languages[`../data/manual/${language}.json`] ?? languages['../data/manual/en.json']!
}

/** "task.updateOwn" → "TASK_UPDATE_OWN", the name of the right in GraphQL and in rights.names. */
export function rightEnum(right: string): string {
  return right.replace(/([a-z])([A-Z])/g, '$1_$2').replace(/\./g, '_').toUpperCase()
}

/** Rights that people with user administration hold (both of the base): the next step is to ask them. */
export function isUserRight(right: string): boolean {
  return right === 'users.manage' || right === 'roles.manage'
}

export interface ManualGroup {
  area: string
  chapters: ManualChapter[]
}

/** The chapters by area in the order of the overview: the areas in order (the appendix last), the chapters by title. */
export function manualGroups(language: string): ManualGroup[] {
  const chapters = manualChapters(language)

  return MANUAL_AREAS
    .map(area => ({ area, chapters: chapters.filter(chapter => chapter.area === area).sort((a, b) => a.title.localeCompare(b.title)) }))
    .filter(group => group.chapters.length > 0)
}

/** All chapters in reading order: the order of the overview, over the borders of the areas. A chapter without the right for it stays in. */
export function manualOrder(language: string): ManualChapter[] {
  return manualGroups(language).flatMap(group => group.chapters)
}
