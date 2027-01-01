import type { TaskStatus } from '~/graphql/generated/graphql'
import { TASK_STATUSES } from '~/graphql/task'
import { helpDone } from '~/utils/help-done'

export const HELP_KANBAN_COLUMN = 'kanban.column'

const KEY = 'mollo.kanban.closedColumns'
/** The switch for ideas and planned tasks from before columns could be closed. */
const OLD_SWITCH = 'mollo.kanban.showIdeas'
const CLOSED_AT_FIRST: readonly TaskStatus[] = ['IDEA', 'PLANNED']

/**
 * Which columns of the board are closed (docs/ux-kanban.md §5.1), remembered in this browser for all projects. At first
 * ideas and planned tasks are; whoever had them switched on starts with every column open. One column always stays open.
 */
export function useKanbanColumns() {
  function read(): TaskStatus[] {
    try {
      const stored: unknown = JSON.parse(localStorage.getItem(KEY) ?? 'null')

      if (Array.isArray(stored)) {
        const known = TASK_STATUSES.filter(status => stored.includes(status))

        return known.length < TASK_STATUSES.length ? known : [...CLOSED_AT_FIRST]
      }

      return localStorage.getItem(OLD_SWITCH) === '1' ? [] : [...CLOSED_AT_FIRST]
    } catch {
      return [...CLOSED_AT_FIRST]
    }
  }

  const closed = ref(read())
  const isClosed = (status: TaskStatus) => closed.value.includes(status)
  const canClose = computed(() => closed.value.length < TASK_STATUSES.length - 1)

  function set(next: TaskStatus[]): void {
    closed.value = next

    try {
      localStorage.setItem(KEY, JSON.stringify(next))
    } catch {
      // Storage blocked: the columns stay like this for this visit.
    }
    helpDone(HELP_KANBAN_COLUMN)
  }

  function close(status: TaskStatus): void {
    if (canClose.value && !isClosed(status)) {
      set([...closed.value, status])
    }
  }

  function open(status: TaskStatus): void {
    if (isClosed(status)) {
      set(closed.value.filter(other => other !== status))
    }
  }

  return { closed: readonly(closed), isClosed, canClose, close, open }
}
