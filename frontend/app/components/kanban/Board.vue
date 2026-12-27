<script setup lang="ts">
import type { ActionMenuItem } from '~/components/ActionMenu.vue'
import type { KanbanColumn, KanbanTask } from '~/composables/useKanbanBoard'
import type { TaskStatus } from '~/graphql/generated/graphql'
import type { Place } from '~/utils/kanban'

/** The open columns side by side, and dragging between them. */
const props = defineProps<{
  columns: readonly KanbanColumn[]
  filtering: boolean
  movable: boolean
  /** Another scope or filter is loading: the old board stays and turns quiet after a moment. */
  busy: boolean
  loadingMore: ReadonlySet<TaskStatus>
  failed: ReadonlySet<TaskStatus>
  menuItems: (task: KanbanTask) => ActionMenuItem[]
}>()

const emit = defineEmits<{
  more: [status: TaskStatus]
  open: [taskId: string]
  edit: [taskId: string]
  drag: [running: boolean]
  move: [taskId: string, status: TaskStatus, place: Place]
}>()

const root = useTemplateRef<HTMLElement>('root')
const { dragged, target, dragOptions } = useKanbanDrag(root, {
  enabled: () => props.movable,
  onStart: () => emit('drag', true),
  onEnd: () => emit('drag', false),
  onDrop: (taskId, status, place) => emit('move', taskId, status, place)
})
</script>

<template>
  <div
    ref="root"
    class="kanban-board"
    :aria-busy="busy"
  >
    <KanbanColumn
      v-for="column in columns"
      :key="column.status"
      :column="column"
      :filtering="filtering"
      :drag-options="dragOptions"
      :loading-more="loadingMore.has(column.status)"
      :failed="failed.has(column.status)"
      :menu-items="menuItems"
      :dragged="dragged"
      :target="target?.status === column.status ? target : null"
      @more="emit('more', column.status)"
      @open="emit('open', $event)"
      @edit="emit('edit', $event)"
    />
  </div>
</template>

<style scoped>
.kanban-board {
  display: grid;
  flex: 1;
  grid-template-columns: repeat(auto-fit, minmax(min(100%, 16rem), 1fr));
  gap: var(--wa-space-m);
  min-block-size: 0;
}

/* Only after 300 ms, so a quick answer does not flicker. */
.kanban-board[aria-busy='true'] {
  opacity: 0.6;
  transition: opacity 0s 300ms;
}
</style>
