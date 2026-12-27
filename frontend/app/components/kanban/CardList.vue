<script setup lang="ts">
import { useDraggable } from 'vue-draggable-plus'
import type { ActionMenuItem } from '~/components/ActionMenu.vue'
import type { KanbanTask } from '~/composables/useKanbanBoard'
import type { DragOptions } from '~/composables/useKanbanDrag'
import type { Place } from '~/utils/kanban'

/** Cards below each other. They can be picked up here; where they land is decided by the board (useKanbanDrag). */
const props = defineProps<{
  tasks: readonly KanbanTask[]
  dragOptions: DragOptions
  menuItems: (task: KanbanTask) => ActionMenuItem[]
  /** Where the dragged card would land in this list: the line stands at the visible neighbour. */
  place: Place | null
  /** The cards say to which todo they belong. */
  withTodo: boolean
}>()

const emit = defineEmits<{ open: [taskId: string], edit: [taskId: string] }>()

useDraggable(useTemplateRef<HTMLElement>('list'), computed(() => props.dragOptions))

function near(taskId: string): 'before' | 'after' | undefined {
  if (!props.place || props.place === 'first') {
    return undefined
  }
  const [side, id] = 'after' in props.place ? ['after' as const, props.place.after] : ['before' as const, props.place.before]

  return id === taskId ? side : undefined
}
</script>

<template>
  <div
    ref="list"
    class="kanban-list"
  >
    <TaskCard
      v-for="task in tasks"
      :key="task.id"
      :task="task"
      :menu-items="menuItems(task)"
      :movable="!dragOptions.disabled"
      :with-todo="withTodo"
      :data-todo="task.todo.id"
      :data-near="near(task.id)"
      @open="emit('open', task.id)"
      @edit="emit('edit', task.id)"
    />
  </div>
</template>

<style scoped>
.kanban-list {
  display: flex;
  flex-direction: column;
  gap: var(--wa-space-xs);
}

/* A card that gets the focus is not hidden below the head of its column. */
.kanban-list :deep(.task-card-title) {
  scroll-margin-block: calc(var(--kanban-sticky-top) + 6rem) var(--wa-space-l);
}

.kanban-dragged {
  opacity: 0.4;
}

.task-card[data-near]::after {
  content: '';
  position: absolute;
  inset-inline: 0;
  block-size: var(--wa-border-width-l);
  border-radius: var(--wa-border-radius-pill);
  background-color: var(--wa-color-brand-fill-loud);
}

.task-card[data-near='before']::after {
  inset-block-start: calc(-0.5 * var(--wa-space-xs) - var(--wa-border-width-l));
}

.task-card[data-near='after']::after {
  inset-block-end: calc(-0.5 * var(--wa-space-xs) - var(--wa-border-width-l));
}
</style>
