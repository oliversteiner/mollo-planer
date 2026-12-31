<script setup lang="ts">
import type { ActionMenuItem } from '~/components/ActionMenu.vue'
import type { TaskLabelItem } from '~/components/TaskLabels.vue'

/**
 * A task on the Kanban board. Click on the title: details; double-click
 * on the card: edit. The menu offers the same without a mouse.
 */
defineProps<{
  task: {
    id: string
    title: string
    icon?: string | null
    status: 'IDEA' | 'PLANNED' | 'OPEN' | 'IN_PROGRESS' | 'REVIEW' | 'DONE'
    dueDate?: string | null
    commentCount: number
    assignee?: { id: string, name: string, avatarUrl?: string | null, isAgent?: boolean | null } | null
    todo: { title: string }
    labels?: readonly TaskLabelItem[]
  }
  menuItems: ActionMenuItem[]
  /** Can it be dragged? */
  movable?: boolean
  /** The name of the todo, where no row above says it. */
  withTodo?: boolean
}>()

const emit = defineEmits<{ open: [], edit: [] }>()

const { t } = useI18n()

/**
 * A double-click starts with two clicks. The details open only when no
 * second click follows, so a double-click shows the edit dialog alone.
 * Keyboard activation (detail 0) opens the details at once.
 */
const DOUBLE_CLICK_MS = 250
let clickTimer: ReturnType<typeof setTimeout> | undefined

function onTitleClick(event: MouseEvent): void {
  clearTimeout(clickTimer)

  if (event.detail === 0) {
    emit('open')
  } else if (event.detail === 1) {
    clickTimer = setTimeout(() => emit('open'), DOUBLE_CLICK_MS)
  }
}

function onDoubleClick(): void {
  clearTimeout(clickTimer)
  emit('edit')
}

onBeforeUnmount(() => clearTimeout(clickTimer))
</script>

<template>
  <article
    class="task-card status-colors"
    :data-id="task.id"
    :data-status="task.status"
    :data-movable="movable ? '' : undefined"
    data-zen-row
    @dblclick="onDoubleClick"
  >
    <div class="task-card-head">
      <ItemIcon
        :name="task.icon"
        fallback="list-check"
        class="task-card-icon"
      />
      <ItemRef
        :id="task.id"
        kind="task"
        data-zen="hide"
      />
      <ActionMenu
        v-if="menuItems.length"
        data-help="task.move"
        :items="menuItems"
        :label="t('kanban.moveMenu', { title: task.title })"
        size="s"
        class="task-card-menu"
      />
    </div>
    <button
      type="button"
      class="task-card-title plain-button"
      @click="onTitleClick"
    >
      {{ task.title }}
    </button>
    <p
      v-if="withTodo"
      class="task-card-todo"
    >
      {{ task.todo.title }}
    </p>
    <TaskLabels
      v-if="task.labels?.length"
      :labels="task.labels"
      data-zen="hide"
    />
    <div class="task-card-foot">
      <DueDate
        :date="task.dueDate"
        :done="task.status === 'DONE'"
        data-zen="hover"
      />
      <span
        v-if="task.commentCount"
        class="task-card-comments"
        data-zen="hide"
      >
        <wa-icon name="comments"></wa-icon>
        {{ task.commentCount }}
        <span class="wa-visually-hidden">{{ t('kanban.comments') }}</span>
      </span>
      <UserAvatar
        v-if="task.assignee"
        :name="task.assignee.name"
        :src="task.assignee.avatarUrl"
        :is-agent="task.assignee.isAgent"
        size="2xs"
        class="task-card-assignee"
      />
    </div>
  </article>
</template>

<style scoped>
/* The left edge shows the status, in the colour of its column. */
.task-card {
  position: relative;
  display: flex;
  flex-direction: column;
  gap: var(--wa-space-xs);
  padding: var(--wa-space-s);
  border: var(--wa-border-width-s) var(--wa-border-style) var(--wa-color-surface-border);
  border-inline-start: var(--wa-border-width-l) solid var(--status-edge);
  border-radius: var(--wa-border-radius-m);
  background-color: var(--wa-color-surface-default);
  box-shadow: var(--wa-shadow-s);
}

.task-card[data-movable] {
  cursor: grab;
}

.task-card:hover {
  border-color: var(--wa-color-brand-border-loud);
  border-inline-start-color: var(--status-edge);
}

.task-card[data-movable]:active {
  cursor: grabbing;
}

.task-card-head {
  display: flex;
  align-items: center;
  gap: var(--wa-space-xs);
}

.task-card-icon {
  color: var(--wa-color-brand-on-quiet);
}

/* Lower than a small button, so the row is no higher than its text; still 24 px and more to hit. */
.task-card-menu {
  /* wa-dropdown is display: contents, a margin would do nothing. */
  display: block;
  margin-block: calc(-1 * var(--wa-space-3xs));
  margin-inline-start: auto;
}

.task-card-menu :deep(wa-button)::part(base) {
  block-size: 1.75rem;
  padding-inline: var(--wa-space-xs);
}

.task-card-title {
  min-inline-size: 0;
  padding: 0;
  border: none;
  background: none;
  color: inherit;
  font: inherit;
  font-weight: var(--wa-font-weight-semibold);
  text-align: start;
  overflow-wrap: anywhere;
  cursor: inherit;
}

.task-card-title:hover {
  color: var(--wa-color-brand-on-quiet);
}

.task-card-title:focus-visible {
  outline: var(--wa-focus-ring);
  outline-offset: var(--wa-focus-ring-offset);
}

.task-card-todo {
  margin: 0;
  color: var(--wa-color-text-quiet);
  font-size: var(--wa-font-size-xs);
  overflow-wrap: anywhere;
}

/* In a narrow column of the board (kanban/Column.vue) every pixel is for the title. */
@container (width <= 15.5rem) {
  .task-card {
    hyphens: auto;
    hyphenate-limit-chars: 7 3 3;
  }

  .task-card-icon {
    display: none;
  }
}

.task-card-foot {
  display: flex;
  align-items: center;
  gap: var(--wa-space-xs);
}

.task-card-comments {
  display: inline-flex;
  align-items: center;
  gap: var(--wa-space-3xs);
  color: var(--wa-color-text-quiet);
  font-size: var(--wa-font-size-xs);
}

.task-card-assignee {
  margin-inline-start: auto;
}
</style>
