<script setup lang="ts">
import type { ActionMenuItem } from '~/components/ActionMenu.vue'
import type { KanbanRow, KanbanTask } from '~/composables/useKanbanBoard'
import type { DragOptions } from '~/composables/useKanbanDrag'
import { HELP_KANBAN_GROUP } from '~/composables/useKanbanGroups'
import type { TaskStatus } from '~/graphql/generated/graphql'
import { milestoneName, type Place } from '~/utils/kanban'

/** A todo in a column: a row over the full width that opens and closes, and its cards (docs/ux-kanban.md §6). */
const props = defineProps<{
  row: KanbanRow
  status: TaskStatus
  open: boolean
  dragOptions: DragOptions
  menuItems: (task: KanbanTask) => ActionMenuItem[]
  place: Place | null
  loadingMore: boolean
  failed: boolean
}>()

const emit = defineEmits<{ toggle: [open: boolean], more: [], openTask: [taskId: string], edit: [taskId: string] }>()

const { t } = useI18n()
const missing = computed(() => (props.row.tasks ? props.row.total - props.row.tasks.length : 0))
const cardsId = computed(() => `kanban-${props.status}-${props.row.todo.id}`)
</script>

<template>
  <div
    class="kanban-group"
    :data-kanban-todo="row.todo.id"
  >
    <button
      type="button"
      class="kanban-group-head plain-button"
      :aria-expanded="open"
      :aria-controls="cardsId"
      :data-help="HELP_KANBAN_GROUP"
      @click="emit('toggle', !open)"
    >
      <wa-icon
        :name="open ? 'chevron-down' : 'chevron-right'"
        class="kanban-group-arrow"
      ></wa-icon>
      <span class="kanban-group-names">
        <span class="kanban-group-title">{{ row.todo.title }}</span>
        <span class="kanban-group-milestone">{{ milestoneName(row.todo.milestone) }}</span>
      </span>
      <wa-badge
        variant="neutral"
        appearance="outlined"
        pill
      >
        {{ row.total }}<span class="wa-visually-hidden"> {{ t('kanban.tasksWord', row.total) }}</span>
      </wa-badge>
    </button>
    <div
      v-show="open"
      :id="cardsId"
      class="kanban-group-cards"
    >
      <template v-if="open">
        <KanbanCardList
          v-if="row.tasks"
          :tasks="row.tasks"
          :drag-options="dragOptions"
          :menu-items="menuItems"
          :with-todo="false"
          :place="place"
          @open="emit('openTask', $event)"
          @edit="emit('edit', $event)"
        />
        <LoadingState
          v-else-if="!failed"
          variant="inline"
        />
        <KanbanMoreButton
          v-if="failed || missing > 0"
          :label="t('kanban.showMore', { count: missing })"
          :loading="loadingMore"
          :failed="failed"
          @more="emit('more')"
        />
      </template>
    </div>
  </div>
</template>

<style scoped>
.kanban-group-cards {
  display: flex;
  flex-direction: column;
  gap: var(--wa-space-xs);
}

.kanban-group-cards:not(:empty) {
  padding-block: var(--wa-space-2xs) var(--wa-space-xs);
}

.kanban-group-head {
  display: flex;
  align-items: flex-start;
  gap: var(--wa-space-xs);
  inline-size: 100%;
  min-block-size: 2.75rem;
  padding: var(--wa-space-xs) var(--wa-space-2xs);
  border: none;
  border-radius: var(--wa-border-radius-m);
  background: none;
  color: inherit;
  font: inherit;
  text-align: start;
  cursor: pointer;
  scroll-margin-block: calc(var(--kanban-sticky-top) + 4rem) var(--wa-space-l);
}

.kanban-group-head:hover {
  background-color: var(--wa-color-neutral-fill-quiet);
}

.kanban-group-head:focus-visible {
  outline: var(--wa-focus-ring);
  outline-offset: var(--wa-focus-ring-offset);
}

.kanban-group-arrow {
  flex: none;
  inline-size: 1em;
  margin-block-start: 0.25em;
  color: var(--wa-color-text-quiet);
  font-size: var(--wa-font-size-s);
}

.kanban-group-names {
  display: flex;
  flex: 1;
  flex-direction: column;
  min-inline-size: 0;
}

/* In full, never cut off (UX rule 15). */
.kanban-group-title {
  font-weight: var(--wa-font-weight-semibold);
  overflow-wrap: anywhere;
}

.kanban-group-milestone {
  color: var(--wa-color-text-quiet);
  font-size: var(--wa-font-size-xs);
  overflow-wrap: anywhere;
}

/* As on the cards (task/Card.vue). */
@container (width <= 15.5rem) {
  .kanban-group-head {
    gap: var(--wa-space-2xs);
    padding-inline: 0;
  }

  .kanban-group-names {
    hyphens: auto;
    hyphenate-limit-chars: 7 3 3;
  }
}
</style>
