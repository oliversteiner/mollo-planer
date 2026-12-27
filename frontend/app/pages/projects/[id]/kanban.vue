<script setup lang="ts">
import { useQuery } from '@vue/apollo-composable'
import type { ActionMenuItem } from '~/components/ActionMenu.vue'
import type { TaskFormTarget } from '~/components/task/FormModal.vue'
import type { KanbanTask } from '~/composables/useKanbanBoard'
import type { KanbanFilterInput, TaskStatus } from '~/graphql/generated/graphql'
import { projectTodosQuery } from '~/graphql/project'
import { deleteTaskMutation, projectMembersQuery, TASK_STATUSES, taskQuery } from '~/graphql/task'
import { BY_DATE, findCard, firstOf, type Place } from '~/utils/kanban'

const { t } = useI18n()
const route = useRoute()
const toast = useToast()

// Someone else's changes show up within 30 seconds (S3f).
useProjectRevisionPolling()
const router = useRouter()
const { projectId, project, can } = useProject()

const { result: membersResult } = useQuery(projectMembersQuery, () => ({ id: projectId.value }))
const { result: todosResult } = useQuery(projectTodosQuery, () => ({ projectId: projectId.value }))

const members = computed(() => (membersResult.value?.project?.members ?? [])
  .map(member => member.user)
  .sort((a, b) => a.name.localeCompare(b.name)))
const todos = computed(() => todosResult.value?.todos ?? [])
/** Without a todo there is nothing to choose and nothing to show. */
const withoutTodos = computed(() => todosResult.value !== undefined && todos.value.length === 0)

// ─── Scope and filter ────────────────────────────────────────────

const scope = useKanbanScope(projectId)

/** Filter by label ("all": none). */
const labelFilter = ref('all')
const filterItems = computed(() => [
  { label: t('labels.allLabels'), value: 'all' },
  ...[...(project.value?.labels ?? [])]
    .sort((a, b) => a.position - b.position)
    .map(label => ({ label: label.name, value: label.id }))
])
const filterNames = computed(() => filterItems.value.filter(item => item.value !== 'all' && item.value === labelFilter.value).map(item => item.label))
const filtering = computed(() => filterNames.value.length > 0)

const filter = computed<KanbanFilterInput>(() => ({
  ...scope.filter.value,
  labelId: filtering.value ? labelFilter.value : null
}))

function resetFilters(): void {
  labelFilter.value = 'all'
}

// ─── Board ───────────────────────────────────────────────────────

/** Ideas and planned tasks have their own columns, shown on request (planer-abgleich §8.2 Nr. 3). */
const HIDDEN_BY_DEFAULT: readonly TaskStatus[] = ['IDEA', 'PLANNED']
const showIdeas = useStoredSwitch('mollo.kanban.showIdeas')

// A link from «Ideen» of the project (?ideas=1) shows the tasks with the status idea.
if (route.query.ideas === '1') {
  showIdeas.value = true
}

const isClosed = (status: TaskStatus) => !showIdeas.value && HIDDEN_BY_DEFAULT.includes(status)

const { board, failedToLoad, changing, reload, loadingMore, failed, loadMore, move, hold } = useKanbanBoard({
  projectId,
  ready: scope.ready,
  filter,
  isClosed,
  statuses: TASK_STATUSES,
  onChanged: scope.confirm
})

const columns = computed(() => board.value?.columns ?? [])
const visibleColumns = computed(() => columns.value.filter(column => !isClosed(column.status)))

/** What the switch hides: the number makes the idea and the plan visible without knowing the switch (Auftrag 90). */
const hiddenHint = computed(() => {
  const count = (status: TaskStatus) => columns.value.find(column => column.status === status)?.total ?? 0
  const [ideas, planned] = [count('IDEA'), count('PLANNED')]

  if (showIdeas.value || ideas + planned === 0) {
    return null
  }

  const parts = {
    ideas: t('kanban.hiddenIdeasCount', { count: ideas }, ideas),
    planned: t('kanban.hiddenPlannedCount', { count: planned }, planned)
  }
  const list = ideas && planned ? t('kanban.hiddenJoin', parts) : ideas ? parts.ideas : parts.planned

  return t('kanban.hiddenSentence', { list })
})

/** The line of text above the board: how many tasks of what, over all columns, also the hidden ones. */
const summary = computed(() => {
  if (!board.value) {
    return null
  }
  const { total, scopeTotal } = board.value
  const from = scope.describe(board.value.milestoneCount)

  return filtering.value
    ? t('kanban.line.filtered', { names: filterNames.value.map(title => t('kanban.line.scopeOne', { title })).join(', '), count: total, total: scopeTotal, scope: from }, scopeTotal)
    : t('kanban.line.tasks', { count: total, scope: from }, total)
})

const chosenScope = computed({
  get: () => scope.scope.value,
  set: (value: string | null) => value && scope.choose(value)
})
/** For screen readers: what happened on the board. */
const announcement = ref('')

/** The title of a card gets the focus, without scrolling unless asked for. */
async function focusCard(taskId: string, scroll = false): Promise<void> {
  await nextTick()
  document.querySelector<HTMLElement>(`.kanban-board [data-id="${taskId}"] .task-card-title`)?.focus({ preventScroll: !scroll })
}

/** The button moves down with the list, so the focus goes to the first new card. */
async function showMore(status: TaskStatus): Promise<void> {
  const added = await loadMore(status)

  if (added?.[0]) {
    announcement.value = t('kanban.loaded', { count: added.length }, added.length)
    await focusCard(added[0].id)
  }
}

// ─── Moving ──────────────────────────────────────────────────────

const canMove = computed(() => can('TASK_MOVE') && !project.value?.archivedAt)

let letGo: (() => void) | null = null

/** While a card is dragged, news from the server wait. */
function onDrag(running: boolean): void {
  letGo?.()
  letGo = running ? hold() : null
}

async function moveTo(taskId: string, status: TaskStatus, place: Place): Promise<boolean> {
  const title = findCard(columns.value, taskId)?.card.title ?? ''
  const column = t(`status.${status}`)
  const moved = await move(taskId, status, place)

  if (moved && isClosed(status)) {
    toast.add({
      title: t('kanban.movedTo', { title, column }),
      color: 'success',
      action: { label: t('kanban.show'), run: () => showInColumn(taskId) }
    })
  } else if (moved) {
    announcement.value = t('kanban.movedTo', { title, column })
  }

  return moved
}

/** The card that gets the focus as soon as it is on the board. */
const awaited = ref<string | null>(null)

watch([columns, awaited], () => {
  if (awaited.value && findCard(columns.value, awaited.value)) {
    void focusCard(awaited.value, true)
    awaited.value = null
  }
})

function showInColumn(taskId: string): void {
  showIdeas.value = true
  awaited.value = taskId
}

/** From the menu: the focus stays with the card, also when it is a new element in another column. */
async function moveFromMenu(taskId: string, status: TaskStatus, place: Place): Promise<void> {
  const moving = moveTo(taskId, status, place)

  await focusCard(taskId, true)
  await moving

  if (document.activeElement === null || document.activeElement === document.body) {
    await focusCard(taskId, true)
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
        onSelect: () => moveFromMenu(task.id, column.status, firstOf(column.tasks ?? [], task.id))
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
    id: 'kanban-ideas',
    label: t(showIdeas.value ? 'zen.hideIdeas' : 'zen.showIdeas'),
    icon: 'lightbulb',
    group: 'action',
    run: () => {
      showIdeas.value = !showIdeas.value
    }
  }
])

function startCreating(): void {
  closeTask()
  editing.value = {}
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
        {{ t('project.tabs.milestones') }}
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
          :data-help="HELP_KANBAN_SCOPE"
        />
        <FormSelect
          v-if="filterItems.length > 1"
          v-model="labelFilter"
          :items="filterItems"
          :label="t('labels.filter')"
          hide-label
          class="kanban-filter"
        />
        <FormSwitch
          v-model="showIdeas"
          :label="t('kanban.showIdeas')"
        />
      </div>

      <p
        v-if="summary && !failedToLoad"
        class="kanban-line"
        data-zen="hide"
      >
        {{ summary }}
        <wa-button
          v-if="filtering"
          size="s"
          appearance="plain"
          variant="brand"
          @click="resetFilters"
        >
          {{ t('kanban.line.reset') }}
        </wa-button>
        <span
          v-if="hiddenHint"
          data-help="kanban-hidden-hint"
        >
          {{ hiddenHint }}
          <wa-button
            size="s"
            appearance="plain"
            variant="brand"
            @click="showIdeas = true"
          >
            {{ t('kanban.hiddenShow') }}
          </wa-button>
        </span>
      </p>

      <!-- A failed load does not stay a spinner: say so and offer to try again (Auftrag 114, the pattern for the other pages). -->
      <AppCallout
        v-if="failedToLoad && !changing"
        variant="danger"
        :description="t('common.loadError')"
      >
        <wa-button
          size="s"
          variant="neutral"
          appearance="outlined"
          @click="reload()"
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
        :columns="visibleColumns"
        :filtering="filtering"
        :movable="canMove"
        :busy="changing"
        :loading-more="loadingMore"
        :failed="failed"
        :menu-items="menuItems"
        @more="showMore"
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
      @close="closeEditing"
    />
  </div>
</template>

<style scoped>
.kanban {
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
