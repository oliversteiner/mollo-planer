<script setup lang="ts">
import { useQuery } from '@vue/apollo-composable'
import type { ActionMenuItem } from '~/components/ActionMenu.vue'
import type { CreatedTask, TaskFormTarget } from '~/components/task/FormModal.vue'
import type { KanbanRow, KanbanTask } from '~/composables/useKanbanBoard'
import type { ToastOptions } from '~/composables/useToast'
import type { KanbanFilterInput, TaskStatus } from '~/graphql/generated/graphql'
import { projectTodosQuery } from '~/graphql/project'
import { deleteTaskMutation, projectMembersQuery, TASK_STATUSES, taskQuery } from '~/graphql/task'
import { BY_DATE, findCard, firstPlace, type NewRow, type Place } from '~/utils/kanban'
import type { Command } from '~/utils/commands'
import { STATUS_ICONS } from '~/utils/status'

const { t } = useI18n()
const route = useRoute()
const toast = useToast()

// Someone else's changes show up within 30 seconds (S3f).
useProjectRevisionPolling()
const router = useRouter()
const { projectId, project, can } = useProject()

const { result: membersResult, error: membersError, refetch: reloadMembers } = useQuery(projectMembersQuery, () => ({ id: projectId.value }))
const { result: todosResult } = useQuery(projectTodosQuery, () => ({ projectId: projectId.value }))

const members = computed(() => (membersResult.value?.project?.members ?? [])
  .map(member => member.user)
  .sort((a, b) => a.name.localeCompare(b.name)))
const todos = computed(() => todosResult.value?.todos ?? [])
/** Without a todo there is nothing to choose and nothing to show. */
const withoutTodos = computed(() => todosResult.value !== undefined && todos.value.length === 0)

// ─── Scope and filter ────────────────────────────────────────────

const scope = useKanbanScope(projectId)

/** Comes with the board, which in turn asks for the filter. */
const former = shallowRef<{ id: string, name: string, avatarUrl?: string | null, isAgent: boolean }[] | null>(null)
const filters = useKanbanFilter({
  members: computed(() => (membersResult.value ? members.value : null)),
  former,
  labels: computed(() => project.value?.labels ?? null)
})

const filter = computed<KanbanFilterInput>(() => ({
  ...scope.filter.value,
  ...(filters.person.value === 'me' || filters.person.value === 'none'
    ? { person: filters.person.value === 'me' ? 'ME' : 'NONE' }
    : { assigneeId: filters.person.value }),
  labelId: filters.label.value?.id ?? null
}))

// ─── Board ───────────────────────────────────────────────────────

const { closed, isClosed, canClose, close, open } = useKanbanColumns()

// A link from «Ideen» of the project (?ideas=1) shows the tasks with the status idea.
if (route.query.ideas === '1') {
  open('IDEA')
}

const groups = useKanbanGroups()
/** One todo needs no rows and no menu for them (UX rule 3). */
const manyTodos = computed(() => todos.value.filter(todo => scope.includes(todo.milestone.id)).length > 1)

/** The todos in the order of the board: by milestone, then by their place in it. */
const todoOrder = computed(() => scope.milestones.value.flatMap(milestone => todos.value.filter(todo => todo.milestone.id === milestone.id).map(todo => ({ todo, milestone }))))

function newRow(todoId: string): NewRow<KanbanRow['todo']> | null {
  const rank = (id: string) => todoOrder.value.findIndex(one => one.todo.id === id)
  const found = todoOrder.value[rank(todoId)]

  return found
    ? { row: { id: todoId, title: found.todo.title, milestone: found.milestone }, isBefore: other => rank(todoId) < rank(other) }
    : null
}

const { board, failedToLoad, changing, reload, loadingMore, failed, loadMore, loadMoreRows, move, hold, settled } = useKanbanBoard({
  projectId,
  ready: computed(() => scope.ready.value && filters.ready.value),
  filter,
  grouped: groups.grouped,
  isClosed,
  isOpen: groups.isOpen,
  openedIn: groups.openedIn,
  statuses: TASK_STATUSES,
  newRow,
  onChanged: () => {
    groups.restart(columns.value)
    scope.confirm()
    filters.confirm()
  }
})

watch(board, (shown) => {
  former.value = shown?.formerMembers ?? null
  groups.keepFirsts(shown?.columns ?? [])
}, { immediate: true, flush: 'sync' })

const columns = computed(() => board.value?.columns ?? [])

/** The board waits for the milestones and, with a person in the address, for the members: they can fail too. */
const membersFailed = computed(() => !filters.ready.value && membersError.value !== null)
const broken = computed(() => failedToLoad.value || scope.failed.value || membersFailed.value)

function retry(): void {
  if (scope.failed.value) {
    void scope.retry()?.catch(() => {})
  }
  if (membersFailed.value) {
    void reloadMembers()?.catch(() => {})
  }
  if (failedToLoad.value) {
    void reload()
  }
}

/** The line of text above the board: how many tasks of what, over all columns, also the closed ones. */
const summary = computed(() => {
  if (!board.value) {
    return null
  }
  const { total, scopeTotal } = board.value
  const from = scope.describe(board.value.milestoneCount)

  return filters.active.value
    ? t('kanban.line.filtered', { names: filters.names.value.map(title => t('kanban.line.scopeOne', { title })).join(', '), count: total, total: scopeTotal, scope: from }, scopeTotal)
    : t('kanban.line.tasks', { count: total, scope: from }, total)
})

const chosenScope = computed({
  get: () => scope.scope.value,
  set: (value: string | null) => value && scope.choose(value)
})
/** «Unreleased» and «all» are the usual views; a single milestone is a filter and is coloured. */
const scopeAccent = computed(() => (scope.milestone.value ? 'var(--wa-color-brand-60)' : undefined))

/** For screen readers: what happened on the board. */
const announcement = ref('')

/** Emptied first: the same sentence twice in a row would not be read again. */
async function announce(text: string): Promise<void> {
  announcement.value = ''
  await nextTick()
  announcement.value = text
}

/** The title of a card gets the focus, without scrolling unless asked for. */
async function focusCard(taskId: string, scroll = false): Promise<void> {
  await nextTick()
  document.querySelector<HTMLElement>(`.kanban-board [data-id="${taskId}"] .task-card-title`)?.focus({ preventScroll: !scroll })
}

/** The button moves down with the list, so the focus goes to the first new card. */
async function showMore(status: TaskStatus, todoId?: string): Promise<void> {
  const added = await loadMore(status, todoId)

  if (added?.[0]) {
    await announce(t('kanban.loaded', { count: added.length }, added.length))
    await focusCard(added[0])
  } else {
    await focusAfterRetry(status, todoId)
  }
}

/** «Try again» has gone: to its successor when it failed again, otherwise to the head of what is there now. */
async function focusAfterRetry(status: TaskStatus, todoId?: string): Promise<void> {
  await nextTick()
  const list = document.querySelector<HTMLElement>(`[data-kanban-column="${status}"]${todoId ? ` [data-kanban-todo="${todoId}"]` : ''}`)

  if (document.activeElement === null || document.activeElement === document.body) {
    const next = list?.querySelector<HTMLElement>('.kanban-more-error wa-button')
      ?? list?.querySelector<HTMLElement>('.kanban-group-head, .kanban-column-close')
    await (next as { updateComplete?: Promise<unknown> } | null | undefined)?.updateComplete
    next?.focus({ preventScroll: true })
  }
}

async function showMoreRows(status: TaskStatus): Promise<void> {
  const added = await loadMoreRows(status)

  if (added?.[0]) {
    await announce(t('kanban.loadedTodos', { count: added.length }, added.length))
    await nextTick()
    document.querySelector<HTMLElement>(`[data-kanban-column="${status}"] [data-kanban-todo="${added[0]}"] .kanban-group-head`)?.focus({ preventScroll: true })
  } else {
    await focusAfterRetry(status)
  }
}

/** The focus goes to the tab of the closed column, or to the close button of the opened one. */
async function closeColumn(status: TaskStatus): Promise<void> {
  close(status)
  await nextTick()
  document.querySelector<HTMLElement>(`[data-kanban-tab="${status}"]`)?.focus()
}

async function openColumn(status: TaskStatus): Promise<void> {
  open(status)
  await nextTick()
  document.querySelector<HTMLElement>(`[data-kanban-column="${status}"] .kanban-column-close`)?.focus()
}

// ─── Moving ──────────────────────────────────────────────────────

const canMove = computed(() => can('TASK_MOVE') && !project.value?.archivedAt)

let letGo: (() => void) | null = null

/** While a card is dragged, news from the server wait. */
function onDrag(running: boolean): void {
  letGo?.()
  letGo = running ? hold() : null
}

/** Returns the message with «Show», if the card went into a closed column. */
async function moveTo(taskId: string, status: TaskStatus, place: Place): Promise<HTMLElement | null> {
  const { title = '', todo } = findCard(columns.value, taskId)?.card ?? {}
  const column = t(`status.${status}`)
  // The row it lands in is open, so the card stays in sight.
  if (todo && status !== BY_DATE) {
    groups.reveal(status, todo.id)
  }
  const moved = await move(taskId, status, place)

  if (moved && isClosed(status)) {
    return toast.add({
      title: t('kanban.movedTo', { title, column }),
      color: 'success',
      action: { label: t('kanban.show'), run: () => showInColumn(taskId, status, todo?.id) }
    })
  }
  if (moved) {
    await announce(t('kanban.movedTo', { title, column }))
  }

  return null
}

/** «Show» in a message: the card gets the focus; where the board does not reach it (too far down), its details open. */
async function showCard(taskId: string): Promise<void> {
  await settled()

  if (findCard(columns.value, taskId)) {
    await focusCard(taskId, true)
  } else {
    openTask(taskId)
  }
}

function showInColumn(taskId: string, status: TaskStatus, todoId?: string): void {
  open(status)
  if (todoId && status !== BY_DATE) {
    groups.reveal(status, todoId)
  }
  void showCard(taskId)
}

/** From the menu: the focus stays with the card, also when it is a new element in another column; a closed one has «Show». */
async function moveFromMenu(taskId: string, status: TaskStatus, place: Place): Promise<void> {
  const moving = moveTo(taskId, status, place)

  await focusCard(taskId, true)
  const message = await moving

  if (document.activeElement === null || document.activeElement === document.body) {
    const button = message?.querySelector<HTMLElement & { updateComplete?: Promise<unknown> }>('.toast-action')
    await nextTick()
    await button?.updateComplete
    await (button ? button.focus() : focusCard(taskId, true))
  }
}

const { mutate: deleteTask } = useProjectMutation(deleteTaskMutation)
const deletion = useDelete<string>(id => deleteTask({ id }))

/** Card menu: edit (if allowed), moving without dragging, then delete (if allowed). */
function menuItems(task: KanbanTask): ActionMenuItem[] {
  const edit: ActionMenuItem[] = task.viewerCanUpdate
    ? [{ label: t('common.edit'), icon: 'pen', onSelect: () => editTask(task.id) }]
    : []
  const remove: ActionMenuItem[] = task.viewerCanDelete
    ? [{ label: t('common.delete'), icon: 'trash', color: 'error', onSelect: () => void deletion.remove(task.id) }]
    : []

  return [...edit, ...moveItems(task), ...remove]
}

/** Up and down count the cards one sees; in «Done» the date decides. */
function moveItems(task: KanbanTask): ActionMenuItem[] {
  const here = findCard(columns.value, task.id)

  if (!canMove.value || !here) {
    return []
  }
  const status = here.status as TaskStatus
  const above = status === BY_DATE ? null : here.above
  const below = status === BY_DATE ? null : here.below

  return [
    ...(above ? [{ label: t('kanban.moveUp'), icon: 'arrow-up', onSelect: () => moveFromMenu(task.id, status, { before: above.id }) }] : []),
    ...(below ? [{ label: t('kanban.moveDown'), icon: 'arrow-down', onSelect: () => moveFromMenu(task.id, status, { after: below.id }) }] : []),
    ...columns.value
      .filter(column => column.status !== status)
      .map(column => ({
        label: t('kanban.moveTo', { column: t(`status.${column.status}`) }),
        icon: 'arrow-right',
        onSelect: () => moveFromMenu(task.id, column.status, firstPlace<KanbanTask>(column, task))
      }))
  ]
}

// ─── Details and editing ─────────────────────────────────────────

/** ?task=… opens the details (link in the mails). */
const editing = ref<TaskFormTarget | null>(null)

const openTaskId = computed(() => (typeof route.query.task === 'string' ? route.query.task : null))

/**
 * Only one overlay at a time: the details (side panel) or the edit
 * dialog. Editing from the details closes them and returns afterwards.
 */
const returnToTaskId = ref<string | null>(null)

function openTask(taskId: string): void {
  editing.value = null
  void router.replace({ query: { ...route.query, task: taskId } })
}

function closeTask(): void {
  // The task is the element of the focus view too: closing it ends the focus.
  const { task: _task, focus: _focus, ...query } = route.query
  void router.replace({ query })
}

// The buttons and filters are hidden in the calm view: the palette keeps them reachable.
useCommands(() => [
  {
    id: 'kanban-task-create',
    label: t('task.create'),
    icon: 'plus',
    group: 'action',
    visible: () => can('TASK_CREATE') && todos.value.length > 0 && !project.value?.archivedAt,
    run: () => startCreating()
  },
  {
    id: 'kanban-mine',
    label: t('kanban.command', { action: t(filters.person.value === 'me' ? 'kanban.commandEveryone' : 'kanban.commandMine') }),
    icon: 'user',
    group: 'action',
    visible: () => filters.personItems.value.some(item => item.value === 'me') && members.value.length > 1,
    run: () => filters.choosePerson(filters.person.value === 'me' ? null : 'me')
  },
  {
    id: 'kanban-reset-filters',
    label: t('kanban.line.reset'),
    icon: 'filter-circle-xmark',
    group: 'action',
    visible: () => filters.active.value,
    run: () => filters.reset()
  },
  {
    id: 'kanban-scope',
    label: t('kanban.command', { action: scope.scope.value === 'all' ? t('kanban.commandUnreleased') : t('kanban.commandAll') }),
    icon: 'flag',
    group: 'action',
    visible: () => scope.milestones.value.length > 1 && (scope.scope.value !== 'all' || scope.withReleases.value),
    run: () => scope.choose(scope.scope.value === 'all' ? 'unreleased' : 'all')
  },
  {
    id: 'kanban-group',
    label: t('kanban.command', { action: t(groups.grouped.value ? 'kanban.commandUngroup' : 'kanban.commandGroup') }),
    icon: 'layer-group',
    group: 'action',
    visible: () => manyTodos.value,
    run: () => groups.setGrouped(!groups.grouped.value)
  },
  {
    id: 'kanban-expand-all',
    label: t('kanban.command', { action: t('kanban.view.expandAll') }),
    icon: 'chevron-down',
    group: 'action',
    visible: () => manyTodos.value && groups.grouped.value,
    run: () => groups.setAll(true)
  },
  {
    id: 'kanban-collapse-all',
    label: t('kanban.command', { action: t('kanban.view.collapseAll') }),
    icon: 'chevron-right',
    group: 'action',
    visible: () => manyTodos.value && groups.grouped.value,
    run: () => groups.setAll(false)
  },
  ...columns.value
    .filter(column => isClosed(column.status) || canClose.value)
    .map<Command>((column) => {
      const name = t(`status.${column.status}`)
      const action = isClosed(column.status) ? t('kanban.openColumn', { column: name, count: column.total }, column.total) : t('kanban.closeColumn', { column: name })

      return {
        id: `kanban-column-${column.status}`,
        label: t('kanban.command', { action }),
        icon: STATUS_ICONS[column.status],
        group: 'action',
        run: () => isClosed(column.status) ? openColumn(column.status) : closeColumn(column.status)
      }
    })
])

/** The first todo the board is about: the very first one of a large project is long released and takes no open task. */
function startCreating(): void {
  const usable = todos.value.filter(todo => scope.includes(todo.milestone.id))
  closeTask()
  editing.value = { todoId: (usable.find(todo => !scope.isReleased(todo.milestone.id)) ?? usable[0])?.id }
}

function startEditing(task: NonNullable<TaskFormTarget['task']>): void {
  editing.value = { task }
}

/** "Edit" in the details: close them, edit, then show them again. */
function editFromDetails(task: NonNullable<TaskFormTarget['task']>): void {
  returnToTaskId.value = task.id
  closeTask()
  startEditing(task)
}

function closeEditing(): void {
  editing.value = null

  if (returnToTaskId.value) {
    openTask(returnToTaskId.value)
    returnToTaskId.value = null
  }
}

const { $apollo } = useNuxtApp()

/** The task whose details are open, if it was on the board then. */
let shown: string | null = null

/** Changed in the details so that it no longer passes the filter: the card is gone, so say it (UX 25). */
async function reportLeft(taskId: string): Promise<void> {
  const { data } = await $apollo.query({ query: taskQuery, variables: { id: taskId }, context: { silentErrors: true } })
  const task = data.task

  if (task && !filters.matches({ assigneeId: task.assignee?.id ?? null, labelIds: task.labels.map(label => label.id) })) {
    toast.add({
      title: t('kanban.leftFilter', { title: task.title }),
      color: 'info',
      action: {
        label: t('kanban.show'),
        run: async () => {
          await filters.reset()
          // The status may have changed too, into a closed column.
          showInColumn(taskId, task.status, task.todo.id)
        }
      }
    })
  }
}

watch(openTaskId, (taskId, before) => {
  if (taskId) {
    if (taskId !== shown) {
      shown = findCard(columns.value, taskId) ? taskId : null
    }
  } else if (before && before === shown && !returnToTaskId.value) {
    shown = null
    void reportLeft(before).catch(() => {})
  }
})

/** A new task that the board does not show: outside the scope, or the filter does not match. */
function createdMessage(task: CreatedTask): ToastOptions | null {
  const milestoneId = todos.value.find(todo => todo.id === task.todoId)?.milestone.id

  if (milestoneId && scope.includes(milestoneId) && filters.matches(task)) {
    return null
  }

  return {
    title: t('kanban.created', { title: task.title }),
    color: 'success',
    action: { label: t('kanban.show'), run: () => openTask(task.id) }
  }
}

/**
 * Double-click or menu: edit the task. The board does not load the
 * description, so the task is fetched first. Without the right to edit
 * this task (task.updateOwn holds per task), the details open instead.
 */
async function editTask(taskId: string): Promise<void> {
  const { data } = await $apollo.query({ query: taskQuery, variables: { id: taskId }, fetchPolicy: 'network-only' })

  if (!data.task?.viewerCanUpdate) {
    openTask(taskId)

    return
  }
  if (openTaskId.value) {
    closeTask()
  }
  startEditing(data.task)
}

const abilities = computed(() => ({
  move: can('TASK_MOVE'),
  comment: can('COMMENT_CREATE')
}))
</script>

<template>
  <div class="kanban">
    <Teleport
      v-if="can('TASK_CREATE')"
      to="#page-actions"
      defer
    >
      <wa-button
        variant="brand"
        data-help="task.create"
        :disabled="!todos.length"
        @click="startCreating"
      >
        <wa-icon
          slot="start"
          name="plus"
        ></wa-icon>
        {{ t('task.create') }}
      </wa-button>
    </Teleport>

    <EmptyState
      v-if="withoutTodos"
      icon="list-check"
      :description="t('kanban.emptyProject')"
    >
      <wa-button
        variant="brand"
        :href="`/projects/${projectId}`"
        @click.prevent="router.push(`/projects/${projectId}`)"
      >
        {{ t('kanban.toMilestones') }}
      </wa-button>
    </EmptyState>

    <template v-else>
      <div
        class="kanban-controls"
        data-zen="hide"
      >
        <FormSelect
          v-if="scope.milestones.value.length > 1"
          v-model="chosenScope"
          :items="scope.items.value"
          :label="t('kanban.scope.label')"
          hide-label
          class="kanban-scope"
          :accent="scopeAccent"
          :data-help="HELP_KANBAN_SCOPE"
        />
        <FormSelect
          v-if="members.length > 1"
          v-model="filters.chosenPerson.value"
          :items="filters.personItems.value"
          :label="t('kanban.person.label')"
          hide-label
          class="kanban-filter kanban-person"
          :accent="filters.personAccent.value"
          :data-help="HELP_KANBAN_PERSON"
        />
        <FormSelect
          v-if="filters.labelItems.value.length > 1"
          v-model="filters.chosenLabel.value"
          :items="filters.labelItems.value"
          :label="t('labels.filter')"
          hide-label
          class="kanban-filter kanban-label"
          :accent="filters.labelAccent.value"
        />
        <KanbanViewMenu
          v-if="manyTodos"
          :grouped="groups.grouped.value"
          @group="groups.setGrouped"
          @expand-all="groups.setAll(true)"
          @collapse-all="groups.setAll(false)"
        />
      </div>

      <!-- In the calm view only while something is left out: tasks would seem to be missing otherwise. -->
      <p
        v-if="summary && !broken"
        class="kanban-line"
        :data-zen="filters.active.value || scope.milestone.value ? undefined : 'hide'"
      >
        {{ summary }}
        <wa-button
          v-if="filters.active.value"
          size="s"
          appearance="plain"
          variant="brand"
          @click="filters.reset()"
        >
          {{ t('kanban.line.reset') }}
        </wa-button>
      </p>

      <!-- A failed load does not stay a spinner: say so and offer to try again (Auftrag 114, the pattern for the other pages). -->
      <AppCallout
        v-if="broken && !changing"
        variant="danger"
        :description="t('common.loadError')"
      >
        <wa-button
          size="s"
          variant="neutral"
          appearance="outlined"
          @click="retry"
        >
          {{ t('common.retry') }}
        </wa-button>
      </AppCallout>
      <LoadingState v-else-if="!board" />
      <EmptyState
        v-else-if="scope.milestone.value && board.scopeTotal === 0"
        icon="list-check"
        :description="t('kanban.emptyMilestone')"
      >
        <wa-button
          v-if="can('TASK_CREATE')"
          variant="brand"
          @click="startCreating"
        >
          <wa-icon
            slot="start"
            name="plus"
          ></wa-icon>
          {{ t('task.create') }}
        </wa-button>
      </EmptyState>
      <KanbanBoard
        v-else
        :columns="columns"
        :closed="closed"
        :filtering="filters.active.value"
        :movable="canMove"
        :busy="changing"
        :is-open="groups.isOpen"
        :loading-more="loadingMore"
        :failed="failed"
        :menu-items="menuItems"
        @open-column="openColumn"
        @close-column="closeColumn"
        @more="showMore"
        @more-rows="showMoreRows"
        @toggle="groups.toggle"
        @reveal="groups.reveal"
        @open="openTask"
        @edit="editTask"
        @drag="onDrag"
        @move="moveTo"
      />
    </template>

    <p
      class="wa-visually-hidden"
      aria-live="polite"
    >
      {{ announcement }}
    </p>

    <TaskDetail
      :task-id="openTaskId"
      :members="members"
      :can="abilities"
      @close="closeTask"
      @edit="editFromDetails"
    />
    <TaskFormModal
      :target="editing"
      :todos="todos"
      :members="members"
      :created-message="createdMessage"
      @close="closeEditing"
    />
  </div>
</template>

<style scoped>
.kanban {
  /* Below the header bar of the app (wa-page measures it); the zen views have their own (zen.css). */
  --kanban-sticky-top: calc(var(--banner-height, 0px) + var(--header-height, 0px) + var(--subheader-height, 0px));

  display: flex;
  flex-direction: column;
  gap: var(--wa-space-m);
  block-size: 100%;
}

.kanban-controls {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: var(--wa-space-s);
}

.kanban-scope {
  inline-size: 21rem;
  max-inline-size: 100%;
}

.kanban-filter {
  inline-size: 13rem;
  max-inline-size: 100%;
}

.kanban-line {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  column-gap: var(--wa-space-xs);
  min-block-size: 2rem;
  margin: 0;
  color: var(--wa-color-text-quiet);
  font-size: var(--wa-font-size-s);
}

@media (max-width: 40em) {
  .kanban-scope,
  .kanban-filter {
    inline-size: 100%;
  }
}
</style>
