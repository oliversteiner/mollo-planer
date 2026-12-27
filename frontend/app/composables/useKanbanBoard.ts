import { useQuery } from '@vue/apollo-composable'
import type { KanbanBoardQuery, KanbanBoardQueryVariables, KanbanColumnInput, KanbanFilterInput, TaskStatus } from '~/graphql/generated/graphql'
import { kanbanBoardQuery } from '~/graphql/kanban'
import { moveTaskMutation } from '~/graphql/task'
import { helpDone } from '~/utils/help-done'
import { BY_DATE, moveCard, placeArguments, type Place } from '~/utils/kanban'

type Board = NonNullable<KanbanBoardQuery['kanbanBoard']>
export type KanbanColumn = Board['columns'][number]
export type KanbanTask = NonNullable<KanbanColumn['tasks']>[number]

export const HELP_KANBAN_MORE = 'kanban.more'

/** How many cards more at a time; the same numbers as at first (backend: Services\KanbanBoard). */
const pageOf = (status: string) => (status === BY_DATE ? 20 : 30)

/**
 * The board of a project. One query brings everything that is shown, and its variables say what that is: scope and
 * filter, closed columns, how many cards of each. So a reload (own change, polling, undo) brings the same again and the
 * board never jumps back to its beginning.
 */
export function useKanbanBoard(options: {
  projectId: Ref<string>
  /** false: the filter is not known yet (the milestones are loading). */
  ready: Ref<boolean>
  filter: Ref<KanbanFilterInput>
  isClosed: (status: TaskStatus) => boolean
  statuses: readonly TaskStatus[]
  /** The board shows the new scope or filter. */
  onChanged?: () => void
}) {
  /** Cards asked for per column, where it is more than the first page. */
  const wanted = reactive(new Map<TaskStatus, number>())

  function variables(): KanbanBoardQueryVariables {
    const columns = options.statuses.map<KanbanColumnInput>(status => options.isClosed(status)
      ? { status, closed: true }
      : { status, first: wanted.get(status) ?? pageOf(status) })

    return { projectId: options.projectId.value, filter: options.filter.value, grouped: false, columns }
  }

  // Later changes go through refetch, which also moves on what a reload asks for.
  const start = shallowRef<KanbanBoardQueryVariables | null>(null)
  watch(options.ready, (ready) => {
    if (ready && !start.value) {
      start.value = variables()
    }
  }, { immediate: true })
  const { result, error, refetch } = useQuery(kanbanBoardQuery, () => start.value!, () => ({ enabled: start.value !== null, fetchPolicy: 'cache-and-network' }))

  /** What the page shows: the answer of the server, or a move that it has not confirmed yet. */
  const board = shallowRef<Board | null>(null)
  /** Above 0 (a move or a drag is running) the board keeps what it shows. */
  const held = ref(0)

  watch([result, held], () => {
    if (held.value === 0 && result.value?.kanbanBoard) {
      board.value = result.value.kanbanBoard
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

  /** The answer to what was just changed (filter, open columns) is on the board. */
  async function settled(): Promise<void> {
    await nextTick()
    await latest
    await nextTick()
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

  watch(() => JSON.stringify(options.filter.value), () => {
    if (start.value) {
      wanted.clear()
      failed.clear()
      void change()
    }
  })
  watch(() => options.statuses.filter(options.isClosed).join(), () => {
    if (start.value) {
      void load()
    }
  })

  // ─── More cards ────────────────────────────────────────────────

  const loadingMore = reactive(new Set<TaskStatus>())
  const failed = reactive(new Set<TaskStatus>())

  const cardsOf = (status: TaskStatus) => board.value?.columns.find(column => column.status === status)?.tasks ?? []

  /** Loads the next cards of a column. Returns the new ones, or null if that failed. */
  async function loadMore(status: TaskStatus): Promise<KanbanTask[] | null> {
    const before = new Set(cardsOf(status).map(task => task.id))

    // After a failure the number has moved on already.
    if (!failed.has(status)) {
      wanted.set(status, (wanted.get(status) ?? pageOf(status)) + pageOf(status))
    }
    failed.delete(status)
    loadingMore.add(status)
    const done = await load()
    loadingMore.delete(status)

    if (!done) {
      failed.add(status)

      return null
    }
    helpDone(HELP_KANBAN_MORE)

    return cardsOf(status).filter(task => !before.has(task.id))
  }

  // ─── Moving ────────────────────────────────────────────────────

  const { mutate: moveTask } = useProjectMutation(moveTaskMutation)

  /** The board shows the move at once; after a refused move it shows the state of the server again. */
  async function move(taskId: string, status: TaskStatus, place: Place): Promise<boolean> {
    const release = hold()

    if (board.value) {
      board.value = { ...board.value, columns: moveCard<KanbanTask, KanbanColumn>(board.value.columns, taskId, status, place) }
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
    move,
    hold,
    settled
  }
}
