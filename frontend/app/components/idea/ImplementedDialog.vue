<script setup lang="ts">
import { useMutation, useQuery } from '@vue/apollo-composable'
import { ideaTodoChoiceQuery, markIdeaImplementedMutation } from '~/graphql/ideas'
import { sidebarProjectsQuery } from '~/graphql/projects'
import { today } from '~/utils/dates'
import { helpDone } from '~/utils/help-done'

/**
 * «Als umgesetzt markieren» (Auftrag 110): with what an open idea was done, a todo of a project or a free reference, and
 * when. The idea is adopted and goes to the archive. What is missing says the server, at its field.
 */
const props = defineProps<{ idea: { id: string, title: string, project?: { id: string, name: string } | null } }>()
const open = defineModel<boolean>('open', { required: true })
const emit = defineEmits<{ done: [] }>()

const { t } = useI18n()
const { errors, pending, run } = useGraphqlForm()
const { mutate: mark } = useMutation(markIdeaImplementedMutation, {
  context: { silentErrors: true },
  refetchQueries: ['Ideas', 'IdeaCounts', 'IdeaFilterOptions', 'ProposalsForMe', 'ProjectHeader']
})

const projectField = ref('')
const todoField = ref<string | null>('')
const reference = ref('')
const day = ref('')

watch([open, () => props.idea.id], ([isOpen]) => {
  if (isOpen) {
    projectField.value = props.idea.project?.id ?? ''
    todoField.value = ''
    reference.value = ''
    day.value = today()
    errors.value = {}
  }
}, { immediate: true })
// A todo belongs to its project: another project, another choice.
watch(projectField, () => {
  todoField.value = ''
})
// The combobox keeps its typed text when its value is emptied from outside; a new element starts empty.
const opened = ref(0)
watch(open, () => {
  opened.value += 1
})

const { result: projects } = useQuery(sidebarProjectsQuery, null, { fetchPolicy: 'cache-first' })
const projectItems = computed(() => {
  const known = (projects.value?.projects ?? []).map(project => ({ value: project.id, label: project.name }))
  const own = props.idea.project

  return [
    { value: '', label: t('ideas.fieldProjectNone') },
    ...known,
    ...(own && !known.some(item => item.value === own.id) ? [{ value: own.id, label: own.name }] : [])
  ]
})
const { result: todos } = useQuery(ideaTodoChoiceQuery, () => ({ projectId: projectField.value }), () => ({
  fetchPolicy: 'cache-and-network',
  enabled: open.value && projectField.value !== ''
}))
const todoItems = computed(() => projectField.value
  ? (todos.value?.todos ?? []).map(todo => ({ value: todo.id, label: `${todo.title} (t-${todo.id})` }))
  : [])

async function save() {
  const done = await run(() => mark({
    id: props.idea.id,
    implementedRef: reference.value.trim() || null,
    implementedAt: day.value || null,
    todoId: todoField.value || null
  }))

  if (done) {
    helpDone('ideas.markImplemented')
    open.value = false
    emit('done')
  }
}
</script>

<template>
  <AppDialog
    v-model:open="open"
    :label="t('ideas.markImplemented')"
  >
    <form
      class="wa-stack wa-gap-m"
      @submit.prevent="save"
    >
      <p class="implemented-idea">
        {{ idea.title }}
      </p>
      <FormSelect
        v-model="projectField"
        :items="projectItems"
        :label="t('ideas.fieldProject')"
      />
      <FormSelect
        :key="`${projectField}-${opened}`"
        v-model="todoField"
        searchable
        :items="todoItems"
        :label="t('ideas.implemented.todo')"
        :hint="projectField ? t('ideas.implemented.todoHint') : t('ideas.implemented.todoNoProject')"
        :error="errors.todoId"
        :disabled="!projectField"
      />
      <FormInput
        v-model="reference"
        name="implementedRef"
        maxlength="255"
        :label="t('ideas.implemented.reference')"
        :hint="t('ideas.implemented.referenceHint')"
        :error="errors.implementedRef"
      />
      <FormInput
        v-model="day"
        type="date"
        name="implementedAt"
        :label="t('ideas.implemented.day')"
        :error="errors.implementedAt"
      />
      <p class="implemented-effect">
        {{ t('ideas.implemented.effect') }}
      </p>
      <button
        type="submit"
        hidden
      />
    </form>
    <template #footer>
      <wa-button
        appearance="plain"
        variant="neutral"
        @click="open = false"
      >
        {{ t('common.cancel') }}
      </wa-button>
      <wa-button
        variant="brand"
        :loading="pending"
        @click="save"
      >
        {{ t('ideas.markImplemented') }}
      </wa-button>
    </template>
  </AppDialog>
</template>

<style scoped>
.implemented-idea {
  margin: 0;
  font-weight: var(--wa-font-weight-semibold);
}

.implemented-effect {
  margin: 0;
  color: var(--wa-color-text-quiet);
}
</style>
