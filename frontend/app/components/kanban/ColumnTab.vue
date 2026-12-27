<script setup lang="ts">
import type { TaskStatus } from '~/graphql/generated/graphql'
import { HELP_KANBAN_COLUMN } from '~/composables/useKanbanColumns'
import { STATUS_ICONS } from '~/utils/status'

/** A closed column: a tab at the left edge of the board. Choosing it opens the column; a card can be dropped on it. */
defineProps<{
  status: TaskStatus
  total: number
  /** The dragged card would land here. */
  over: boolean
}>()

const { t } = useI18n()
</script>

<template>
  <button
    type="button"
    class="kanban-tab status-colors plain-button"
    :data-status="status"
    :data-kanban-tab="status"
    :data-over="over ? '' : undefined"
    :data-help="HELP_KANBAN_COLUMN"
    :aria-label="t('kanban.openColumn', { column: t(`status.${status}`), count: total }, total)"
  >
    <span class="kanban-tab-content">
      <wa-badge
        variant="neutral"
        appearance="filled"
        pill
        class="kanban-pill"
      >{{ total }}</wa-badge>
      <wa-icon :name="STATUS_ICONS[status]"></wa-icon>
      <span class="kanban-tab-title">{{ t(`status.${status}`) }}</span>
    </span>
  </button>
</template>

<style scoped>
/* flex: a button centres its content otherwise, and it could not stick to the top. */
.kanban-tab {
  display: flex;
  justify-content: center;
  align-items: flex-start;
  inline-size: 2.75rem;
  padding: var(--wa-space-xs) 0;
  border: none;
  border-radius: var(--wa-border-radius-l);
  background-color: var(--status-fill);
  color: var(--status-text);
  font: inherit;
  font-weight: var(--wa-font-weight-semibold);
  cursor: pointer;
}

.kanban-tab:hover {
  background-color: color-mix(in oklab, var(--status-fill) 88%, var(--status-text));
}

.kanban-tab:focus-visible {
  outline: var(--wa-focus-ring);
  outline-offset: var(--wa-focus-ring-offset);
}

.kanban-tab[data-over] {
  outline: var(--wa-border-width-m) solid var(--wa-color-brand-border-loud);
}

/* Stays in view while scrolling, like the heads of the open columns. */
.kanban-tab-content {
  position: sticky;
  inset-block-start: calc(var(--kanban-sticky-top) + var(--wa-space-xs));
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: var(--wa-space-s);
}

/* Reads upwards. */
.kanban-tab-title {
  transform: rotate(180deg);
  white-space: nowrap;
  writing-mode: vertical-rl;
}

.kanban-pill {
  --wa-color-fill-normal: var(--wa-color-surface-default);
  --wa-color-on-normal: var(--wa-color-text-normal);
}

@media (max-width: 40em) {
  .kanban-tab {
    inline-size: auto;
    padding: var(--wa-space-2xs) var(--wa-space-s);
  }

  .kanban-tab-content {
    position: static;
    flex-direction: row;
  }

  .kanban-tab-title {
    transform: none;
    writing-mode: horizontal-tb;
  }
}
</style>
