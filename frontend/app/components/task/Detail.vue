<script setup lang="ts">
import { useQuery } from '@vue/apollo-composable'
import type { ShareTask } from '~/utils/share'
import { setTaskLabelsMutation } from '~/graphql/labels'
import { addTaskCommitMutation, assignTaskMutation, removeTaskCommitMutation, deleteTaskMutation, moveTaskMutation, TASK_STATUSES, taskQuery, updateTaskMutation } from '~/graphql/task'

/**
 * Details of a task in a side panel: status, assignee, due date,
 * description and comments. Moving and commenting follow the project's
 * abilities; changing, assigning and deleting follow the task's own answers
 * (Task.viewerCan*), since task.updateOwn holds per task (docs/fix-m1-f4.md F4.5).
 */
const props = defineProps<{
  taskId: string | null
  members: { id: string, name: string, isActive?: boolean }[]
  can: {
    move: boolean
    comment: boolean
  }
}>()

const emit = defineEmits<{
  close: []
  edit: [task: { id: string, title: string, dueDate?: string | null, icon?: string | null, description?: Record<string, unknown> | null }]
}>()

const { t } = useI18n()
const toast = useToast()

/**
 * Set when the task is deleted here: the panel closes at once, before the
 * page has changed the route, so useDelete waits for it (F5.1).
 */
const closing = ref(false)
watch(() => props.taskId, () => {
  closing.value = false
})

/**
 * Esc in the focus view closes the panel by itself (wa-drawer); the focus ends and the detail stays as it was, so the
 * panel is shown again: `open` goes false for one tick, then true, which sets the attribute anew.
 */
const reopening = ref(false)

async function leaveFocusKeepOpen(): Promise<void> {
  reopening.value = true
  await leaveFocus()
  // The panel is still closing (its animation); it opens again when that is over.
  await new Promise(resolve => setTimeout(resolve, 400))
  reopening.value = false
}

const open = computed({
  get: () => props.taskId !== null && !closing.value && !reopening.value,
  set: (value: boolean) => {
    if (!value) {
      // Esc or "back" in the focus view leave only the focus: the detail stays open as before (ZF5).
      if (focusing.value) {
        void leaveFocusKeepOpen()
      } else {
        emit('close')
      }
    }
  }
})

const { result, loading } = useQuery(taskQuery, () => ({ id: props.taskId ?? '' }), () => ({
  enabled: props.taskId !== null,
  fetchPolicy: 'cache-and-network'
}))
const task = computed(() => (props.taskId ? result.value?.task ?? null : null))
const may = computed(() => ({
  update: task.value?.viewerCanUpdate ?? false,
  assign: task.value?.viewerCanAssignSelf ?? false,
  delete: task.value?.viewerCanDelete ?? false
}))

const statusItems = computed(() => TASK_STATUSES.map(status => ({ label: t(`status.${status}`), value: status })))
/** Members first; people who may manage members can also take somebody in. */
const assignee = useAssigneeChoice(() => props.members, () => task.value?.viewerCanAssign ?? false, () => task.value?.assignee?.id ?? null)

const { mutate: moveTask } = useProjectMutation(moveTaskMutation)
const { mutate: assignTask } = useProjectMutation(assignTaskMutation)
const { mutate: deleteTask } = useProjectMutation(deleteTaskMutation)
const { mutate: setTaskLabels } = useProjectMutation(setTaskLabelsMutation)
const { mutate: updateTask } = useProjectMutation(updateTaskMutation)
const { mutate: addTaskCommit } = useProjectMutation(addTaskCommitMutation)
const { mutate: removeTaskCommit } = useProjectMutation(removeTaskCommitMutation)
const { errors: commitErrors, run: runCommit } = useGraphqlForm()

const { mode, focusing, enterFocus, leaveFocus } = useViewMode()
/** Open in the normal view, closed in the calm and focus views; the person can still change it. */
const commentsOpen = ref(mode.value === 'full')

useCommands(() => [{
  id: 'task-focus',
  label: t('zen.focusTask'),
  icon: 'bullseye',
  group: 'action',
  visible: () => task.value !== null && !focusing.value,
  run: () => enterFocus({ kind: 'task', id: task.value!.id })
}])

watch(mode, (value) => {
  commentsOpen.value = value === 'full'
})

/** Labels of the project; one the task has that is not among them (any more) can only be removed. */
const setLabels = computed(() => task.value?.todo.milestone.project.labels ?? [])
const setLabelIds = computed(() => setLabels.value.map(label => label.id))
const extraLabels = computed(() => (task.value?.labels ?? []).filter(label => !setLabelIds.value.includes(label.id)))

/** Share task data derived from the GraphQL result. */
const shareTask = computed<ShareTask | null>(() => {
  const t = task.value
  if (!t) return null
  return {
    id: t.id,
    title: t.title,
    description: t.description,
    dueDate: t.dueDate,
    status: t.status,
    assignee: t.assignee,
    todo: { title: t.todo.title },
    milestone: { title: t.todo.milestone.title },
    project: { name: t.todo.milestone.project.name }
  }
})

async function changeLabels(ids: string[]): Promise<void> {
  if (task.value) {
    await setTaskLabels({ taskId: task.value.id, labelIds: ids }).catch(() => null)
  }
}

/** A new status puts the task at the end of that column. */
async function changeStatus(status: (typeof TASK_STATUSES)[number]): Promise<void> {
  if (task.value && status !== task.value.status) {
    await moveTask({ id: task.value.id, status, position: 100000 }).catch(() => null)
  }
}

/**
 * The commits of the task (Auftrag 48): a hash is added, «none» (only for a done task) replaces the list, removing
 * «none» clears it. The backend checks the format and the release rules.
 */
async function addCommit(value: string): Promise<void> {
  if (!task.value) return
  const id = task.value.id
  await runCommit(async () => {
    await (value.toLowerCase() === 'none' ? updateTask({ id, input: { commit: 'none' } }) : addTaskCommit({ id, sha: value }))
  })
}

async function removeCommit(sha: string): Promise<void> {
  if (!task.value) return
  const id = task.value.id
  await runCommit(async () => {
    await (sha === 'none' ? updateTask({ id, input: { commit: null } }) : removeTaskCommit({ id, sha }))
  })
}

async function changeAssignee(value: string | null): Promise<void> {
  if (task.value && value !== (task.value.assignee?.id ?? null)) {
    const joining = assignee.willJoin(value)
    const result = await assignTask({ id: task.value.id, assigneeId: value }).catch(() => null)

    if (result && value) {
      toast.add({ title: t('task.assigned'), description: t('task.assignedMail'), color: 'success' })
      if (joining) {
        assignee.announceJoined(value)
      }
    }
  }
}

const deletion = useDelete<string>(id => deleteTask({ id }), {
  onDeleted: () => {
    closing.value = true
    emit('close')
  }
})
</script>

<template>
  <AppDrawer
    v-model:open="open"
    :label="task?.title ?? t('task.loading')"
    :description="task ? `${task.todo.milestone.title} · ${task.todo.title}` : undefined"
    class="task-drawer"
  >
    <template
      v-if="task"
      #description-prefix
    >
      <ItemRef
        :id="task.id"
        kind="task"
        class="task-drawer-ref"
      />
    </template>
    <LoadingState
      v-if="loading && !task"
    />
    <EmptyState
      v-else-if="!task"
      icon="list-check"
      :title="t('task.notFound')"
    />
    <div
      v-else
      class="wa-stack wa-gap-l"
    >
      <div class="wa-cluster wa-gap-s wa-align-items-center">
        <ItemIcon
          :name="task.icon"
          fallback="list-check"
          class="task-big-icon"
        />
        <DueDate
          :date="task.dueDate"
          :done="task.status === 'DONE'"
        />
        <div class="wa-cluster wa-gap-3xs task-tools">
          <wa-button
            appearance="plain"
            variant="neutral"
            size="s"
            data-zen="focus-hide"
            @click="enterFocus({ kind: 'task', id: task.id })"
          >
            <wa-icon
              slot="start"
              name="bullseye"
            ></wa-icon>
            {{ t('zen.focus') }}
          </wa-button>
          <wa-button
            v-if="may.update"
            appearance="outlined"
            variant="neutral"
            size="s"
            @click="emit('edit', task)"
          >
            <wa-icon
              slot="start"
              name="pen"
            ></wa-icon>
            {{ t('common.edit') }}
          </wa-button>
          <wa-button
            v-if="may.delete"
            appearance="plain"
            variant="danger"
            size="s"
            @click="task && deletion.remove(task.id)"
          >
            <wa-icon
              name="trash"
              :label="t('common.delete')"
            ></wa-icon>
          </wa-button>
        </div>
      </div>

      <TaskShareSection
        v-if="shareTask"
        :tasks="[shareTask]"
        :name="shareTask.title"
        data-zen="hide"
      />

      <div class="task-fields">
        <FormSelect
          v-if="can.move"
          :model-value="task.status"
          :items="statusItems"
          :label="t('task.status')"
          @update:model-value="value => value && changeStatus(value as (typeof TASK_STATUSES)[number])"
        />
        <FormField
          v-else
          :label="t('task.status')"
        >
          <StatusBadge :status="task.status" />
        </FormField>

        <TaskCommitList
          v-if="may.update || task.commits.length || task.withoutCommit"
          :commits="task.commits"
          :without-commit="task.withoutCommit"
          :editable="may.update"
          :can-none="task.status === 'DONE'"
          :repository="task.todo.milestone.project.repository"
          :error="commitErrors.commit ?? commitErrors.sha"
          data-zen="hide"
          @add="addCommit"
          @remove="removeCommit"
        />

        <FormPersonSelect
          v-if="may.assign"
          :model-value="task.assignee?.id ?? null"
          :groups="assignee.groups.value"
          :label="t('task.assignee')"
          :hint="assignee.hint.value"
          clearable
          @update:model-value="changeAssignee"
        />
        <FormField
          v-else
          :label="t('task.assignee')"
        >
          <span class="wa-body-s">{{ task.assignee?.name ?? t('task.nobody') }}</span>
        </FormField>
      </div>

      <LabelPicker
        v-if="may.update && (setLabels.length || extraLabels.length)"
        data-zen="hide"
        :model-value="task.labels.map(label => label.id)"
        :labels="setLabels"
        :extra="extraLabels"
        :label="t('labels.field')"
        @update:model-value="changeLabels"
      />
      <FormField
        v-else-if="task.labels.length"
        :label="t('labels.field')"
        data-zen="hide"
      >
        <TaskLabels
          :labels="task.labels"
          :set-label-ids="setLabelIds"
        />
      </FormField>

      <section class="wa-stack wa-gap-xs">
        <p
          v-if="task.userStory"
          class="wa-body-s"
        >
          {{ t('task.story.sentence', { role: task.userStory.role, goal: task.userStory.goal, benefit: task.userStory.benefit }) }}
        </p>
        <h3 class="wa-heading-s">
          {{ t('item.fields.description') }}
        </h3>
        <RichTextView
          :content="task.description"
          class="wa-body-s"
        />
        <p
          v-if="!task.description"
          class="wa-body-s wa-color-text-quiet"
        >
          {{ t('task.noDescription') }}
        </p>
      </section>

      <wa-divider data-zen="hide"></wa-divider>

      <!-- Calm view: the comments are closed under the content (docs/zen-modus.md §4.5), open in the normal view. -->
      <wa-details
        :open="commentsOpen"
        appearance="plain"
        @wa-show="commentsOpen = true"
        @wa-hide="commentsOpen = false"
      >
        <span slot="summary">{{ t('task.commentsSummary', { count: task.comments.length }, task.comments.length) }}</span>
        <TaskComments
          :task-id="task.id"
          :comments="task.comments"
          :can-comment="can.comment"
        />
      </wa-details>
    </div>
  </AppDrawer>
</template>

<style scoped>
.task-drawer-ref {
  margin-inline-end: var(--wa-space-xs);
}

.task-drawer {
  --size: 36rem;
}

.task-big-icon {
  font-size: var(--wa-font-size-2xl);
  color: var(--wa-color-brand-on-quiet);
}

.task-tools {
  margin-inline-start: auto;
}

.task-fields {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(12rem, 1fr));
  gap: var(--wa-space-m);
}
</style>
