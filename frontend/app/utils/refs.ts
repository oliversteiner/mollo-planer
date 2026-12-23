/**
 * References like «k-1460» in a text, and where a hit of the search leads (Auftrag 127 B). The parser is the twin of
 * App\Core\Search\RefParser in the backend: both run the cases of backend/tests/Fixtures/refs.json, so they cannot
 * drift apart.
 *
 * Prefixes k task, t todo, m milestone, p project, i idea, d document; three spellings each (t-123, t123, t 123),
 * capitals do not matter. A bare number is no reference. A capital M glued to digits («M13») is the number of a
 * milestone in the current project, but only when there is one. A range «k-1..k-5» gives the single references.
 * At most 10, each once, in the order of the text; «k-new-1» (a dry run id) is none.
 */
export type RefPrefix = 'k' | 't' | 'm' | 'p' | 'i' | 'd' | 'M'

export interface ParsedRef {
  prefix: RefPrefix
  number: number
}

export const MAX_REFS = 10

const PATTERN = /(?<![A-Za-z0-9_])([ktmpid])(?:-|\s)?(\d{1,9})(?:\.\.(?:\1-?)?(\d{1,9}))?(?![A-Za-z0-9_])/gi

export function parseRefs(input: string, milestoneNumbers = false): ParsedRef[] {
  const found = new Map<string, ParsedRef>()

  for (const match of input.matchAll(PATTERN)) {
    const first = Number(match[2])
    const last = match[3] !== undefined ? Number(match[3]) : first
    const isNumber = milestoneNumbers && match[1] === 'M' && /^M\d/.test(match[0]) && last === first
    const prefix = (isNumber ? 'M' : match[1]!.toLowerCase()) as RefPrefix

    for (let n = first; n <= last && found.size < MAX_REFS * 4; n++) {
      const key = `${prefix}:${n}`

      if (!found.has(key)) {
        found.set(key, { prefix, number: n })
      }
    }
  }

  return [...found.values()].slice(0, MAX_REFS)
}

/** The kind of the hit, as the backend names it (SearchHit.kind). */
export type SearchKind = 'task' | 'todo' | 'milestone' | 'project' | 'idea' | 'document'

export interface SearchHitLike {
  kind: string
  id: string
  projectId?: string | null
  trashed: boolean
}

/**
 * The route of a hit. A deleted thing leads to the trash that holds it: the trash of its project, or the general trash
 * for a deleted project and a deleted idea.
 */
export function searchHitRoute(hit: SearchHitLike): string {
  const project = hit.projectId ?? ''

  if (hit.trashed) {
    return hit.kind === 'project' || hit.kind === 'idea' || !project ? '/trash' : `/projects/${project}/trash`
  }

  switch (hit.kind) {
    case 'task':
      return `/projects/${project}?task=${hit.id}`
    case 'todo':
      return `/projects/${project}?todo=${hit.id}&focus=1`
    case 'milestone':
      return `/projects/${project}#milestone-${hit.id}`
    case 'project':
      return `/projects/${hit.id}`
    case 'idea':
      return `/ideas?idea=${hit.id}`
    default:
      return `/projects/${project}/documents/${hit.id}`
  }
}

/** The symbol of a kind (Font Awesome names without style). */
export function searchKindIcon(kind: string): string {
  return ({ task: 'list-check', todo: 'list', milestone: 'flag', project: 'folder', idea: 'lightbulb', document: 'file-lines' } as Record<string, string>)[kind] ?? 'angle-right'
}

/**
 * A task, a todo and a milestone can share an id, so a hit is kept by its reference (k-4, t-4), not by its id: otherwise
 * the cache would melt two hits into one.
 */
export const searchTypePolicies = {
  SearchHit: { keyFields: ['ref'] }
}
