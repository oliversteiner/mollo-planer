import { useQuery } from '@vue/apollo-composable'
import type { KanbanBoardQuery, KanbanBoardQueryVariables, KanbanColumnInput, KanbanFilterInput, TaskStatus } from '~/graphql/generated/graphql'
import { kanbanBoardQuery } from '~/graphql/kanban'
import { moveTaskMutation } from '~/graphql/task'
import { helpDone } from '~/utils/help-done'
import { BY_DATE, fillRows, isUnloaded, moveCard, placeArguments, type NewRow, type Place } from '~/utils/kanban'

type Board = NonNullable<KanbanBoardQuery['kanbanBoard']>
export type KanbanColumn = Board['columns'][number]
export type KanbanRow = KanbanColumn['todos'][number]
export type KanbanTask = NonNullable<KanbanColumn['tasks']>[number]

export const HELP_KANBAN_MORE = 'kanban.more'

/** How many cards and rows more at a time; the same numbers as at first (backend: Services\KanbanBoard). */
const pageOf = (status: string) => (status === BY_DATE ? 20 : 30)
const ROWS = 50

/** The name of a list that can have more: the cards of a column, the cards of a todo in it, or its rows. */
export const listKey = (status: TaskStatus, part?: string) => (part ? `${status}:${part}` : status)
const ALL_ROWS = 'rows'

/**
 * The board of a project. One query brings everything that is shown, and its variables say what that is: scope and
 * filter, grouping, closed columns, open rows, how many cards of each. So a reload (own change, polling, undo) brings
 * the same again and the board never jumps back to its beginning.
 */
export function useKanbanBoard(options: {
  projectId: Ref<string>
  /** false: the filter is not known yet (the milestones are loading). */
  ready: Ref<boolean>
  filter: Ref<KanbanFilterInput>
  grouped: Readonly<Ref<boolean>>
  isClosed: (status: TaskStatus) => boolean
  isOpen: (status: TaskStatus, todoId: string, index: number) => boolean
  /** Rows opened by hand, also where the board does not show them yet. */
  openedIn: (status: TaskStatus) => string[]
  statuses: readonly TaskStatus[]
  /** For a card that moves into a column where its todo has no row yet. */
  newRow: (todoId: string) => NewRow<KanbanRow['todo']> | null
  /** The board shows the new scope or filter. */
  onChanged?: () => void
}) {
  /** Cards (or rows) asked for per list, where it is more than the first page. */
  const wanted = reactive(new Map<string, number>())

  function columnWish(status: TaskStatus): KanbanColumnInput {
    if (options.isClosed(status)) {
      return { status, closed: true }
    }
    const rows = board.value?.columns.find(column => column.status === status)?.todos ?? []
    // Also the first one, which the server opens anyway: it may not be the first any more when the answer comes.
    const open = rows.filter((row, index) => options.isOpen(status, row.todo.id, index)).map(row => row.todo.id)
    const todos = options.grouped.value ? [...new Set([...open, ...options.openedIn(status)])] : []

    return {
      status,
      first: wanted.get(status) ?? pageOf(status),
      todoRows: wanted.get(listKey(status, ALL_ROWS)) ?? ROWS,
      todos: todos.map(id => ({ id, first: wanted.get(listKey(status, id)) ?? pageOf(status) }))
    }
  }

  function variables(): KanbanBoardQueryVariables {
    return { projectId: options.projectId.value, filter: options.filter.value, grouped: options.grouped.value, columns: options.statuses.map(columnWish) }
  }

  /** What the page shows: the answer of the server, or a move that it has not confirmed yet. */
  const board = shallowRef<Board | null>(null)

  // Later changes go through refetch, which also moves on what a reload asks for.
  const start = shallowRef<KanbanBoardQueryVariables | null>(null)
  watch(options.ready, (ready) => {
    if (ready && !start.value) {
      start.value = variables()
    }
  }, { immediate: true })
  /** Changed in place: true while a part is loaded whose error stands at its own place. */
  const context = { silentErrors: false }
  const { result, error, refetch } = useQuery(kanbanBoardQuery, () => start.value!, () => ({ enabled: start.value !== null, fetchPolicy: 'cache-and-network', context }))

  /** Above 0 (a move or a drag is running) the board keeps what it shows. */
  const held = ref(0)

  watch([result, held], () => {
    const loaded = result.value?.kanbanBoard

    if (loaded && held.value === 0) {
      board.value = loaded
    } else if (loaded && board.value) {
      board.value = { ...board.value, columns: fillRows<KanbanTask, KanbanColumn>(board.value.columns, loaded.columns) }
    }
  }, { immediate: true, flush: 'sync' })

  function hold(): () => void {
    held.value += 1

    return () => {
      held.value -= 1
    }
  }

  let latest: Promise<boolean> = Promise.resolve(true)

  function load(): Promise<boolean> {
    latest = Promise.resolve(refetch(variables())).then(() => true, () => false)

    return latest
  }

  /** A part of the board; when it fails, the list says so. */
  async function loadPart(): Promise<boolean> {
    context.silentErrors = true
    const loading = load()

    try {
      return await loading
    } finally {
      context.silentErrors = false
    }
  }

  /** The answer to what was just changed (filter, open columns and rows) is on the board. */
  async function settled(): Promise<void> {
    let awaited: Promise<boolean>

    // The answer to a new filter may show that a row still has to be loaded.
    do {
      await nextTick()
      awaited = latest
      await awaited
      await nextTick()
    } while (awaited !== latest)
  }

  // ─── Scope, filter, closed columns ─────────────────────────────

  /** Another scope or filter is on its way; the old board stays until the answer is there. */
  const changing = ref(0)
  const changeFailed = ref(false)

  async function change(): Promise<boolean> {
    changing.value += 1
    const done = await load()
    changing.value -= 1

    if (changing.value === 0) {
      changeFailed.value = !done
      if (done) {
        options.onChanged?.()
      }
    }

    return done
  }

  watch(() => JSON.stringify([options.filter.value, options.grouped.value]), () => {
    if (start.value) {
      wanted.clear()
      failed.clear()
      void change()
    }
  })

  // ─── Columns and rows opened later ─────────────────────────────

  const loadingMore = reactive(new Set<string>())
  const failed = reactive(new Set<string>())

  /** Open on the page, but its cards are not there: a column or a row was opened, or a row became the first one. */
  const missing = computed(() => (board.value?.columns ?? []).filter(column => !options.isClosed(column.status)).flatMap(column => isUnloaded(column)
    ? [listKey(column.status)]
    : column.todos.filter((row, index) => !row.tasks && options.isOpen(column.status, row.todo.id, index)).map(row => listKey(column.status, row.todo.id))))

  async function loadMissing(): Promise<void> {
    const asked = missing.value
    asked.forEach(key => failed.delete(key))

    if (!await loadPart()) {
      asked.filter(key => missing.value.includes(key)).forEach(key => failed.add(key))
    }
  }

  // While another scope is loading its answer comes first; what is still missing then is asked for after it.
  watch(() => (changing.value === 0 ? missing.value.filter(key => !failed.has(key)).join() : ''), (keys) => {
    if (keys) {
      void loadMissing()
    }
  })

  // ─── More cards, more rows ─────────────────────────────────────

  function idsOf(status: TaskStatus, part?: string): string[] {
    const column = board.value?.columns.find(one => one.status === status)

    if (part === ALL_ROWS) {
      return column?.todos.map(row => row.todo.id) ?? []
    }

    return (part ? column?.todos.find(row => row.todo.id === part)?.tasks : column?.tasks)?.map(task => task.id) ?? []
  }

  /** Loads the next part of a list. Returns the new ids, or null if that failed. */
  async function loadList(status: TaskStatus, part: string | undefined, page: number): Promise<string[] | null> {
    const key = listKey(status, part)
    const before = new Set(idsOf(status, part))

    // After a failure the number has moved on already.
    if (!failed.has(key)) {
      wanted.set(key, (wanted.get(key) ?? page) + page)
    }
    failed.delete(key)
    loadingMore.add(key)
    const done = await loadPart()
    loadingMore.delete(key)

    if (!done) {
      failed.add(key)

      return null
    }
    helpDone(HELP_KANBAN_MORE)

    return idsOf(status, part).filter(id => !before.has(id))
  }

  /** More cards of a column, or of one todo in it; where the row could not be loaded at all, that is tried again. */
  async function loadMore(status: TaskStatus, todoId?: string): Promise<string[] | null> {
    const key = listKey(status, todoId)

    if (missing.value.includes(key)) {
      await loadMissing()

      return failed.has(key) ? null : idsOf(status, todoId)
    }

    return loadList(status, todoId, pageOf(status))
  }

  const loadMoreRows = (status: TaskStatus) => loadList(status, ALL_ROWS, ROWS)

  // ─── Moving ────────────────────────────────────────────────────

  const { mutate: moveTask } = useProjectMutation(moveTaskMutation)

  /** The board shows the move at once; after a refused move it shows the state of the server again. */
  async function move(taskId: string, status: TaskStatus, place: Place): Promise<boolean> {
    const release = hold()

    if (board.value) {
      board.value = { ...board.value, columns: moveCard<KanbanTask, KanbanColumn>(board.value.columns, taskId, status, place, options.newRow) }
    }

    try {
      await moveTask({ id: taskId, status, ...placeArguments(taskId, place) })

      return true
    } catch {
      await load()

      return false
    } finally {
      release()
    }
  }

  return {
    board,
    /** The first load failed, or the one after a new scope or filter: what is shown would not be true. */
    failedToLoad: computed(() => changeFailed.value || (error.value !== null && board.value === null)),
    changing: computed(() => changing.value > 0),
    reload: change,
    loadingMore,
    failed,
    loadMore,
    loadMoreRows,
    move,
    hold,
    settled
  }
}
