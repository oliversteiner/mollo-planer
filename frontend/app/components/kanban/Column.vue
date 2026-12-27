<script setup lang="ts">
import type { ActionMenuItem } from '~/components/ActionMenu.vue'
import type { KanbanColumn, KanbanTask } from '~/composables/useKanbanBoard'
import type { DragOptions, DropTarget } from '~/composables/useKanbanDrag'
import { BY_DATE } from '~/utils/kanban'

/** One open column of the board: its head with the real number, the loaded cards and the way to the rest. */
const props = defineProps<{
  column: KanbanColumn
  filtering: boolean
  dragOptions: DragOptions
  loadingMore: boolean
  failed: boolean
  menuItems: (task: KanbanTask) => ActionMenuItem[]
  dragged: string | null
  /** Where the dragged card would land, when that is in this column. */
  target: DropTarget | null
}>()

const emit = defineEmits<{ more: [], open: [taskId: string], edit: [taskId: string] }>()

const { t } = useI18n()

const byDate = computed(() => props.column.status === BY_DATE)
const cards = computed(() => props.column.tasks ?? [])
const missing = computed(() => (props.column.tasks ? props.column.total - cards.value.length : 0))
const comesFromHere = computed(() => cards.value.some(task => task.id === props.dragged))
</script>

<template>
  <section
    class="kanban-column"
    :aria-label="t(`status.${column.status}`)"
    :data-kanban-column="column.status"
    :data-over="target?.place && !comesFromHere ? '' : undefined"
  >
    <header class="kanban-column-head">
      <h2 class="kanban-column-title">
        {{ t(`status.${column.status}`) }}
      </h2>
      <small
        v-if="byDate"
        class="kanban-column-order"
      >{{ t('kanban.newestFirst') }}</small>
      <wa-badge
        variant="neutral"
        appearance="filled"
        pill
        class="kanban-column-count"
      >
        {{ column.total }}<span class="wa-visually-hidden"> {{ t('kanban.tasksWord', column.total) }}</span>
      </wa-badge>
      <p
        v-if="target?.hint"
        class="kanban-hint"
      >
        <wa-icon name="circle-info"></wa-icon>
        {{ t('kanban.hintByDate') }}
      </p>
    </header>

    <LoadingState
      v-if="!column.tasks"
      variant="inline"
    />
    <p
      v-else-if="!cards.length"
      class="kanban-empty"
    >
      {{ t(filtering ? 'kanban.emptyFiltered' : 'kanban.empty') }}
    </p>
    <KanbanCardList
      v-else
      :tasks="cards"
      :drag-options="dragOptions"
      :menu-items="menuItems"
      :place="byDate ? null : target?.place ?? null"
      @open="emit('open', $event)"
      @edit="emit('edit', $event)"
    />
    <KanbanMoreButton
      v-if="missing > 0"
      :label="t(byDate ? 'kanban.showOlder' : 'kanban.showMore', { count: missing })"
      :loading="loadingMore"
      :failed="failed"
      @more="emit('more')"
    />
  </section>
</template>

<style scoped>
.kanban-column {
  container-type: inline-size;
  display: flex;
  flex-direction: column;
  gap: var(--wa-space-xs);
  min-inline-size: 0;
  min-block-size: 12rem;
  padding: var(--wa-space-xs);
  border-radius: var(--wa-border-radius-l);
  background-color: var(--wa-color-surface-raised);
}

.kanban-column[data-over] {
  outline: 2px solid var(--wa-color-brand-border-loud);
  outline-offset: -2px;
}

.kanban-column-head {
  position: relative;
  display: flex;
  align-items: center;
  gap: var(--wa-space-xs);
  padding: 0 var(--wa-space-3xs);
}

.kanban-column-title {
  margin: 0;
  font-size: var(--wa-font-size-m);
  font-weight: var(--wa-font-weight-semibold);
}

.kanban-column-order {
  color: var(--wa-color-text-quiet);
}

.kanban-column-count {
  margin-inline-start: auto;
}

@container (width <= 15.5rem) {
  .kanban-column-order {
    display: none;
  }
}

/* Over the cards, so that nothing shifts under the pointer. */
.kanban-hint {
  position: absolute;
  z-index: 1;
  inset-block-start: 100%;
  inset-inline: 0;
  display: flex;
  align-items: baseline;
  gap: var(--wa-space-xs);
  margin: 0;
  padding: var(--wa-space-xs) var(--wa-space-s);
  border-radius: var(--wa-border-radius-m);
  background-color: var(--wa-color-brand-fill-quiet);
  color: var(--wa-color-brand-on-quiet);
  font-size: var(--wa-font-size-s);
  box-shadow: var(--wa-shadow-m);
  pointer-events: none;
}

.kanban-empty {
  margin: 0;
  padding: var(--wa-space-s);
  color: var(--wa-color-text-quiet);
  font-size: var(--wa-font-size-s);
}
</style>
