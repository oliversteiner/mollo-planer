import type { UseDraggableOptions } from 'vue-draggable-plus'
import type { TaskStatus } from '~/graphql/generated/graphql'
import { BY_DATE, placeAt, type Place } from '~/utils/kanban'

/** What happens if the card is dropped here: it gets a place, or a hint says why nothing happens. */
export interface DropTarget {
  status: TaskStatus
  place: Place | null
  hint: 'byDate' | 'otherTodo' | null
  /** The row of the card's own todo that the pointer is over; closed, it opens after a moment. */
  row?: string
}

/** For SortableJS, one instance per list of cards (kanban/CardList.vue). */
export type DragOptions = Pick<UseDraggableOptions<unknown>, 'draggable' | 'disabled' | 'ghostClass' | 'onStart' | 'onMove' | 'onEnd'>

/**
 * Dragging cards on the board. SortableJS only picks the card up (mouse, touch, scrolling at the edge); it never moves
 * an element, the board is Vue's alone. Where the card would land is read from the pointer: the column below it and the
 * visible cards above and below (docs/ux-kanban.md §8.1).
 *
 * The root holds columns `[data-kanban-column]` with cards `.task-card[data-id][data-todo]`, in grouped columns inside
 * `[data-kanban-todo]`, and tabs `[data-kanban-tab]` of closed
 * columns.
 */
export function useKanbanDrag(root: Ref<HTMLElement | null>, options: {
  enabled: () => boolean
  onStart: () => void
  onEnd: () => void
  onDrop: (taskId: string, status: TaskStatus, place: Place) => void
  /** The card was held over the row of its own todo (as on the project page). */
  onHold: (status: TaskStatus, todoId: string) => void
}) {
  const dragged = ref<string | null>(null)
  const target = shallowRef<DropTarget | null>(null)
  /** false when the drag is given up (Escape): then there is no drop. */
  let released = false

  function targetAt(x: number, y: number): DropTarget | null {
    const below = document.elementFromPoint(x, y)
    const tab = below?.closest<HTMLElement>('[data-kanban-tab]')
    const column = below?.closest<HTMLElement>('[data-kanban-column]')
    const card = root.value?.querySelector<HTMLElement>(`.task-card[data-id="${dragged.value}"]`)

    if (tab && root.value?.contains(tab)) {
      return { status: tab.dataset.kanbanTab as TaskStatus, place: 'first', hint: null }
    }
    if (!column || !card || !root.value?.contains(column)) {
      return null
    }
    const status = column.dataset.kanbanColumn as TaskStatus

    if (status === BY_DATE) {
      return column.contains(card) ? { status, place: null, hint: 'byDate' } : { status, place: 'first', hint: null }
    }
    const group = below?.closest<HTMLElement>('[data-kanban-todo]')
    const todoId = card.dataset.todo!

    // Grouped: the card keeps its todo, so only the cards of its own row are neighbours.
    if (column.querySelector('[data-kanban-todo]') && group?.dataset.kanbanTodo !== todoId) {
      const stays = column.contains(card)

      return { status, place: stays ? null : 'first', hint: stays && group ? 'otherTodo' : null }
    }
    const cards = [...(group ?? column).querySelectorAll<HTMLElement>('.task-card')]
    const index = cards.filter((other) => {
      const box = other.getBoundingClientRect()

      return other !== card && box.top + box.height / 2 < y
    }).length

    return { status, place: placeAt(cards.map(other => other.dataset.id!), dragged.value!, index), hint: null, ...(group ? { row: todoId } : {}) }
  }

  let holding: ReturnType<typeof setTimeout> | undefined

  /** Another row or none: the waiting starts again. */
  watch(() => (target.value?.row ? `${target.value.status}:${target.value.row}` : null), () => {
    clearTimeout(holding)
    const { status, row } = target.value ?? {}

    if (status && row) {
      holding = setTimeout(() => options.onHold(status, row), 600)
    }
  })

  function follow(event: MouseEvent | TouchEvent): void {
    const point = 'touches' in event ? event.touches[0] : event

    if (point) {
      const next = targetAt(point.clientX, point.clientY)

      if (JSON.stringify(next) !== JSON.stringify(target.value)) {
        target.value = next
      }
    }
    // Also where no list is (the head, an empty column) the browser must allow the drop.
    if (event.type === 'dragover' && target.value?.place) {
      event.preventDefault()
    }
  }

  const release = () => {
    released = true
  }
  // Native dragging sends dragover and drop, the fallback for touch sends pointer or touch events.
  const moves = ['dragover', 'pointermove', 'touchmove'] as const
  const releases = ['drop', 'pointerup', 'touchend'] as const

  function listen(): void {
    moves.forEach(type => window.addEventListener(type, follow, { capture: true, passive: type !== 'dragover' }))
    releases.forEach(type => window.addEventListener(type, release, { capture: true }))
  }

  function unlisten(): void {
    moves.forEach(type => window.removeEventListener(type, follow, { capture: true }))
    releases.forEach(type => window.removeEventListener(type, release, { capture: true }))
  }

  const dragOptions = computed<DragOptions>(() => ({
    draggable: '.task-card',
    disabled: !options.enabled(),
    ghostClass: 'kanban-dragged',
    onStart: (event) => {
      dragged.value = event.item.dataset.id ?? null
      released = false
      options.onStart()
      listen()
    },
    onMove: () => false,
    onEnd: () => {
      const taskId = dragged.value
      const { status, place } = target.value ?? {}

      unlisten()
      dragged.value = null
      target.value = null
      options.onEnd()

      if (released && taskId && status && place) {
        options.onDrop(taskId, status, place)
      }
    }
  }))

  onBeforeUnmount(() => {
    unlisten()
    clearTimeout(holding)
  })

  return { dragged: readonly(dragged), target, dragOptions }
}
