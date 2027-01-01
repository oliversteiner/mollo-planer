import { cleanPath, type ZenAreas } from '#layers/core/app/utils/zen-areas'

/**
 * The areas of the planner Zen starts with (docs/zen-modus.md §4.4), registered in plugins/zen.ts: the dashboard, my tasks,
 * ideas, the assistant, and in a project the timeline, the kanban, the todos and the documents (list, one document, its
 * history). An open task or todo stays, it is the same page. Without a remembered area it is "Meine Tasks".
 */
export const plannerZenAreas: ZenAreas = {
  content: [/^\/$/, /^\/my-tasks$/, /^\/ideas$/, /^\/assistant$/, /^\/projects\/[^/]+$/, /^\/projects\/[^/]+\/(kanban|todos|documents)$/, /^\/projects\/[^/]+\/documents\/[^/]+(\/history)?$/],
  // The help stays where it is in Zen (it is read, not left); it is not a work area, so it is never remembered for Zen.
  stay: [/^\/help(\/[^/]+)?$/],
  fallback: '/my-tasks',
  // One document and its history are remembered as the list of documents, because the document may be gone the next day.
  remember: path => path.replace(/^(\/projects\/[^/]+\/documents)\/[^/]+(?:\/history)?$/, '$1')
}

/** The project id in a project path, or null. */
export function projectIdOf(path: string): string | null {
  return /^\/projects\/([^/]+)/.exec(cleanPath(path))?.[1] ?? null
}

/** The part of the path after the project: '' (timeline), 'kanban', 'todos' or 'documents' (also one document and its history). */
export function projectPageOf(path: string): '' | 'kanban' | 'todos' | 'documents' {
  const page = /^\/projects\/[^/]+\/(kanban|todos|documents)(?:\/|$)/.exec(cleanPath(path))?.[1]

  return page === 'kanban' || page === 'todos' || page === 'documents' ? page : ''
}
