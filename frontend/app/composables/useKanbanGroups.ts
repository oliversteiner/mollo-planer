import type { TaskStatus } from '~/graphql/generated/graphql'
import { helpDone } from '~/utils/help-done'

export const HELP_KANBAN_VIEW = 'kanban.view'
export const HELP_KANBAN_GROUP = 'kanban.group'

/**
 * Grouping the board by todo (docs/ux-kanban.md §6): on by default and remembered in this browser for all projects.
 * Which rows are open is per column, for this visit only. In every column the first todo is open, until all are
 * expanded or collapsed; a row the person has toggled keeps its state.
 */
export function useKanbanGroups() {
  const grouped = useStoredSwitch('mollo.kanban.groupByTodo', true)
  const rule = ref<'first' | 'all' | 'none'>('first')
  const toggled = reactive(new Map<string, boolean>())
  const keyOf = (status: TaskStatus, todoId: string) => `${status}:${todoId}`

  function isOpen(status: TaskStatus, todoId: string, index: number): boolean {
    return toggled.get(keyOf(status, todoId)) ?? (rule.value === 'all' || (rule.value === 'first' && index === 0))
  }

  /** Opened without being asked: a card has just landed there. */
  function reveal(status: TaskStatus, todoId: string): void {
    toggled.set(keyOf(status, todoId), true)
  }

  function toggle(status: TaskStatus, todoId: string, open: boolean): void {
    toggled.set(keyOf(status, todoId), open)
    helpDone(HELP_KANBAN_GROUP)
  }

  function setAll(open: boolean): void {
    toggled.clear()
    rule.value = open ? 'all' : 'none'
    helpDone(HELP_KANBAN_VIEW)
  }

  function setGrouped(on: boolean): void {
    grouped.value = on
    helpDone(HELP_KANBAN_VIEW)
    helpDone(HELP_KANBAN_GROUP)
  }

  /** The todos opened by hand in a column, also those the board does not show yet. */
  const openedIn = (status: TaskStatus) => [...toggled].filter(([key, open]) => open && key.startsWith(`${status}:`)).map(([key]) => key.slice(status.length + 1))

  return { grouped: readonly(grouped), isOpen, reveal, toggle, setAll, setGrouped, openedIn }
}
