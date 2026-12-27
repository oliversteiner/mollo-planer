<script setup lang="ts">
import type { ActionMenuItem } from '~/components/ActionMenu.vue'
import { listKey, type KanbanColumn, type KanbanTask } from '~/composables/useKanbanBoard'
import type { DragOptions, DropTarget } from '~/composables/useKanbanDrag'
import type { TaskStatus } from '~/graphql/generated/graphql'
import { HELP_KANBAN_COLUMN } from '~/composables/useKanbanColumns'
import { BY_DATE, isUnloaded, listsOf } from '~/utils/kanban'
import { STATUS_ICONS } from '~/utils/status'

/** One open column of the board: its head with the real number, the loaded cards and the way to the rest. */
const props = defineProps<{
  column: KanbanColumn
  filtering: boolean
  /** false for the last open column. */
  closable: boolean
  dragOptions: DragOptions
  isOpen: (status: TaskStatus, todoId: string, index: number) => boolean
  /** Lists that are loading or could not be loaded, by listKey. */
  loadingMore: ReadonlySet<string>
  failed: ReadonlySet<string>
  menuItems: (task: KanbanTask) => ActionMenuItem[]
  dragged: string | null
  /** Where the dragged card would land, when that is in this column. */
  target: DropTarget | null
}>()

const emit = defineEmits<{
  close: []
  more: [todoId?: string]
  moreRows: []
  toggle: [todoId: string, open: boolean]
  open: [taskId: string]
  edit: [taskId: string]
}>()

const { t } = useI18n()

const byDate = computed(() => props.column.status === BY_DATE)
const cards = computed(() => props.column.tasks ?? [])
const missingRows = computed(() => (props.column.todos.length ? props.column.todoTotal - props.column.todos.length : 0))
const missing = computed(() => (props.column.tasks ? props.column.total - cards.value.length : 0))
/** Does the head stick to the top? Then its corners are square, so that no card shows through beside them. */
const stuck = ref(false)
const top = useTemplateRef<HTMLElement>('top')
const head = useTemplateRef<HTMLElement>('head')
let observer: IntersectionObserver | null = null

onMounted(() => {
  if (typeof IntersectionObserver === 'undefined' || !top.value || !head.value) {
    return
  }
  const offset = Math.ceil(Number.parseFloat(getComputedStyle(head.value).insetBlockStart) || 0)

  observer = new IntersectionObserver(([entry]) => {
    stuck.value = entry !== undefined && !entry.isIntersecting && entry.boundingClientRect.top <= offset
  }, { rootMargin: `-${offset}px 0px 0px 0px` })
  observer.observe(top.value)
})
onBeforeUnmount(() => observer?.disconnect())

const comesFromHere = computed(() => listsOf(props.column).flat().some(task => task.id === props.dragged))
</script>

<template>
  <section
    class="kanban-column"
    :aria-label="t(`status.${column.status}`)"
    :data-kanban-column="column.status"
    :data-over="target?.place && !comesFromHere ? '' : undefined"
  >
    <span
      ref="top"
      class="kanban-column-top"
    />
    <header
      ref="head"
      class="kanban-column-head status-colors"
      :data-status="column.status"
      :data-stuck="stuck ? '' : undefined"
    >
      <wa-icon
        :name="STATUS_ICONS[column.status]"
        class="kanban-column-icon"
      ></wa-icon>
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
      <wa-button
        v-if="closable"
        size="s"
        variant="neutral"
        appearance="plain"
        class="kanban-column-close"
        :data-help="HELP_KANBAN_COLUMN"
        :title="t('kanban.closeColumn', { column: t(`status.${column.status}`) })"
        @click="emit('close')"
      >
        <wa-icon
          name="angles-left"
          :label="t('kanban.closeColumn', { column: t(`status.${column.status}`) })"
        ></wa-icon>
      </wa-button>
      <p
        v-if="target?.hint"
        class="kanban-hint"
      >
        <wa-icon name="circle-info"></wa-icon>
        {{ t(target.hint === 'byDate' ? 'kanban.hintByDate' : 'kanban.hintOtherTodo') }}
      </p>
    </header>

    <template v-if="isUnloaded(column)">
      <KanbanMoreButton
        v-if="failed.has(column.status)"
        label=""
        :loading="false"
        failed
        @more="emit('more')"
      />
      <LoadingState
        v-else
        variant="inline"
      />
    </template>
    <p
      v-else-if="column.total === 0"
      class="kanban-empty"
    >
      {{ t(filtering ? 'kanban.emptyFiltered' : 'kanban.empty') }}
    </p>
    <template v-else-if="column.tasks">
      <KanbanCardList
        :tasks="cards"
        :drag-options="dragOptions"
        :menu-items="menuItems"
        with-todo
        :place="byDate ? null : target?.place ?? null"
        @open="emit('open', $event)"
        @edit="emit('edit', $event)"
      />
      <KanbanMoreButton
        v-if="missing > 0"
        :label="t(byDate ? 'kanban.showOlder' : 'kanban.showMore', { count: missing })"
        :loading="loadingMore.has(column.status)"
        :failed="failed.has(column.status)"
        @more="emit('more')"
      />
    </template>
    <template v-else>
      <KanbanGroup
        v-for="(row, index) in column.todos"
        :key="row.todo.id"
        :row="row"
        :status="column.status"
        :open="isOpen(column.status, row.todo.id, index)"
        :drag-options="dragOptions"
        :menu-items="menuItems"
        :place="target?.row === row.todo.id ? target.place : null"
        :loading-more="loadingMore.has(listKey(column.status, row.todo.id))"
        :failed="failed.has(listKey(column.status, row.todo.id))"
        @toggle="emit('toggle', row.todo.id, $event)"
        @more="emit('more', row.todo.id)"
        @open-task="emit('open', $event)"
        @edit="emit('edit', $event)"
      />
      <KanbanMoreButton
        v-if="missingRows > 0"
        :label="t('kanban.showMoreTodos', { count: missingRows })"
        :loading="loadingMore.has(listKey(column.status, 'rows'))"
        :failed="failed.has(listKey(column.status, 'rows'))"
        @more="emit('moreRows')"
      />
    </template>
  </section>
</template>

<style scoped>
.kanban-column {
  container-type: inline-size;
  position: relative;
  display: flex;
  flex-direction: column;
  gap: var(--wa-space-xs);
  min-inline-size: 0;
  min-block-size: 12rem;
  padding: 0 var(--wa-space-xs) var(--wa-space-xs);
  border-radius: var(--wa-border-radius-l);
  background-color: var(--wa-color-surface-raised);
}

.kanban-column[data-over] {
  outline: var(--wa-border-width-m) solid var(--wa-color-brand-border-loud);
  outline-offset: calc(-1 * var(--wa-border-width-m));
}

.kanban-column-top {
  position: absolute;
  inset-block-start: 0;
  block-size: 1px;
}

/* The colour of the status over the full width of the column; stays in view while scrolling. */
.kanban-column-head {
  position: sticky;
  z-index: 2;
  inset-block-start: var(--kanban-sticky-top);
  display: flex;
  align-items: center;
  gap: var(--wa-space-xs);
  min-block-size: 3.25rem;
  margin-inline: calc(-1 * var(--wa-space-xs));
  padding-inline: var(--wa-space-s) var(--wa-space-2xs);
  border-start-start-radius: var(--wa-border-radius-l);
  border-start-end-radius: var(--wa-border-radius-l);
  background-color: var(--status-fill);
  color: var(--status-text);
}

.kanban-column-head[data-stuck] {
  border-radius: 0;
}

.kanban-column-icon {
  flex: none;
}

.kanban-column-title {
  margin: 0;
  color: inherit;
  font-size: var(--wa-font-size-m);
  font-weight: var(--wa-font-weight-semibold);
  white-space: nowrap;
}

.kanban-column-count {
  --wa-color-fill-normal: var(--wa-color-surface-default);
  --wa-color-on-normal: var(--wa-color-text-normal);

  margin-inline-start: auto;
}

.kanban-column-close::part(base) {
  padding-inline: var(--wa-space-2xs);
  color: var(--status-text);
}

@container (width <= 15.5rem) {
  .kanban-column-order {
    display: none;
  }

  .kanban-column-head {
    gap: var(--wa-space-2xs);
    padding-inline-start: var(--wa-space-xs);
  }
}

/* Over the cards, so that nothing shifts under the pointer. */
.kanban-hint {
  position: absolute;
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
