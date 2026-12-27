<script setup lang="ts">
import type { ActionMenuItem } from '~/components/ActionMenu.vue'
import type { KanbanColumn, KanbanTask } from '~/composables/useKanbanBoard'
import type { TaskStatus } from '~/graphql/generated/graphql'
import type { Place } from '~/utils/kanban'

/** The board: closed columns as tabs at the left edge, the open ones side by side, and dragging between all of them. */
const props = defineProps<{
  columns: readonly KanbanColumn[]
  closed: readonly TaskStatus[]
  filtering: boolean
  movable: boolean
  /** Another scope or filter is loading: the old board stays and turns quiet after a moment. */
  busy: boolean
  isOpen: (status: TaskStatus, todoId: string, index: number) => boolean
  loadingMore: ReadonlySet<string>
  failed: ReadonlySet<string>
  menuItems: (task: KanbanTask) => ActionMenuItem[]
}>()

const emit = defineEmits<{
  openColumn: [status: TaskStatus]
  closeColumn: [status: TaskStatus]
  more: [status: TaskStatus, todoId?: string]
  moreRows: [status: TaskStatus]
  toggle: [status: TaskStatus, todoId: string, open: boolean]
  /** A card was held over the row of its todo: open it. */
  reveal: [status: TaskStatus, todoId: string]
  open: [taskId: string]
  edit: [taskId: string]
  drag: [running: boolean]
  move: [taskId: string, status: TaskStatus, place: Place]
}>()

const opened = computed(() => props.columns.filter(column => !props.closed.includes(column.status)))
const tabs = computed(() => props.columns.filter(column => props.closed.includes(column.status)))

const root = useTemplateRef<HTMLElement>('root')
const { dragged, target, dragOptions } = useKanbanDrag(root, {
  enabled: () => props.movable,
  onStart: () => emit('drag', true),
  onEnd: () => emit('drag', false),
  onDrop: (taskId, status, place) => emit('move', taskId, status, place),
  onHold: (status, todoId) => emit('reveal', status, todoId)
})
</script>

<template>
  <div
    ref="root"
    class="kanban-board"
    :aria-busy="busy"
  >
    <div
      v-if="tabs.length"
      class="kanban-tabs"
    >
      <KanbanColumnTab
        v-for="column in tabs"
        :key="column.status"
        :status="column.status"
        :total="column.total"
        :over="target?.status === column.status"
        @click="emit('openColumn', column.status)"
      />
    </div>
    <div class="kanban-columns">
      <KanbanColumn
        v-for="column in opened"
        :key="column.status"
        :column="column"
        :filtering="filtering"
        :closable="opened.length > 1"
        :drag-options="dragOptions"
        :is-open="isOpen"
        :loading-more="loadingMore"
        :failed="failed"
        :menu-items="menuItems"
        :dragged="dragged"
        :target="target?.status === column.status ? target : null"
        @close="emit('closeColumn', column.status)"
        @more="emit('more', column.status, $event)"
        @more-rows="emit('moreRows', column.status)"
        @toggle="(todoId, open) => emit('toggle', column.status, todoId, open)"
        @open="emit('open', $event)"
        @edit="emit('edit', $event)"
      />
    </div>
  </div>
</template>

<style scoped>
.kanban-board {
  display: flex;
  flex: 1;
  gap: var(--wa-space-m);
}

.kanban-tabs {
  display: flex;
  gap: var(--wa-space-2xs);
}

.kanban-columns {
  display: grid;
  flex: 1;
  grid-template-columns: repeat(auto-fit, minmax(min(100%, 10.5rem), 1fr));
  gap: var(--wa-space-m);
  min-inline-size: 0;
}

@media (max-width: 40em) {
  .kanban-board {
    flex-direction: column;
  }

  .kanban-tabs {
    flex-wrap: wrap;
  }

  .kanban-columns {
    grid-template-columns: minmax(0, 1fr);
  }
}

/* Only after 300 ms, so a quick answer does not flicker. */
.kanban-board[aria-busy='true'] {
  opacity: 0.6;
  transition: opacity 0s 300ms;
}
</style>
