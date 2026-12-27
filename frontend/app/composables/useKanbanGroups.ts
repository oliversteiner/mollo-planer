import type { TaskStatus } from '~/graphql/generated/graphql'
import { helpDone } from '~/utils/help-done'

export const HELP_KANBAN_VIEW = 'kanban.view'
export const HELP_KANBAN_GROUP = 'kanban.group'

/**
 * Grouping the board by todo (docs/ux-kanban.md §6): on by default and remembered in this browser for all projects.
 * Which rows are open is per column, for this visit only. In every column the first todo is open, until all are
 * expanded or collapsed; a row the person has toggled keeps its state. «The first» is the one that was first when the
 * board came: a todo that appears before it later does not close what someone is reading.
 */
export function useKanbanGroups() {
  const grouped = useStoredSwitch('mollo.kanban.groupByTodo', true)
  const rule = ref<'first' | 'all' | 'none'>('first')
  const firsts = reactive(new Map<TaskStatus, string>())
  const toggled = reactive(new Map<string, boolean>())
  const keyOf = (status: TaskStatus, todoId: string) => `${status}:${todoId}`

  function isOpen(status: TaskStatus, todoId: string, index: number): boolean {
    return toggled.get(keyOf(status, todoId)) ?? (rule.value === 'all' || (rule.value === 'first' && (firsts.has(status) ? firsts.get(status) === todoId : index === 0)))
  }

  function keepFirsts(columns: readonly { status: TaskStatus, todos: readonly { todo: { id: string } }[] }[]): void {
    for (const { status, todos } of columns) {
      if (todos[0] && !firsts.has(status)) {
        firsts.set(status, todos[0].todo.id)
      }
    }
  }

  /** Another scope, filter or grouping: the board begins at the top again. */
  function restart(columns: Parameters<typeof keepFirsts>[0]): void {
    firsts.clear()
    keepFirsts(columns)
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

  return { grouped: readonly(grouped), isOpen, keepFirsts, restart, reveal, toggle, setAll, setGrouped, openedIn }
}
