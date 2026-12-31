<script setup lang="ts">
import { useMutation } from '@vue/apollo-composable'
import type { AgentPageQuery } from '~/graphql/generated/graphql'
import { setAgentProjectsMutation } from '~/graphql/agents'
import { projectChanges } from '~/utils/agents'

/**
 * The section «Projekte» on the page of an agent (docs/ux-agenten.md 7.3): tick boxes, a summary of what will change
 * («Hinzu / Entfernt»), saved only with «Projekte speichern». Each change is made on its own: when one is refused,
 * exactly that row keeps its wish and shows the reason, the others are saved; nothing is lost without a word.
 */
type Agent = NonNullable<AgentPageQuery['agent']>

const props = defineProps<{
  agent: Agent
  /** Projects the viewer may put the agent into: not archived, with the right to manage members. */
  projects: readonly { id: string, name: string }[]
}>()

const emit = defineEmits<{ dirty: [dirty: boolean] }>()

const { t } = useI18n()
const toast = useToast()
const { mutate: setProjects } = useMutation(setAgentProjectsMutation, { refetchQueries: 'active', awaitRefetchQueries: true })

const manageable = computed(() => new Set(props.projects.map(project => project.id)))
/** The projects of the agent that this person can change; the rest stays as it is. */
const original = computed(() => props.agent.projects.map(project => project.id).filter(id => manageable.value.has(id)))
const selected = ref<string[]>([...original.value])
const rowErrors = ref<Record<string, string>>({})
const saving = ref(false)

/** Set when the person ticks something: from then on the list of the server no longer overwrites the choice. */
const touched = ref(false)

watch(() => props.agent.id, () => {
  selected.value = [...original.value]
  rowErrors.value = {}
  touched.value = false
})
// The list of projects arrives after the agent: take it over as long as nothing was ticked by hand.
watch(original, (next) => {
  if (!touched.value) {
    selected.value = [...next]
  }
})

function onSelect(value: string[]): void {
  selected.value = value
  touched.value = true
}

const changes = computed(() => projectChanges(original.value, selected.value))
const dirty = computed(() => changes.value.add.length > 0 || changes.value.remove.length > 0)
watch(dirty, value => emit('dirty', value), { immediate: true })

const names = (ids: readonly string[]): string => ids.map(id => props.projects.find(project => project.id === id)?.name ?? id).join(', ')

async function save(): Promise<void> {
  if (!dirty.value || saving.value) {
    return
  }
  saving.value = true
  rowErrors.value = {}

  try {
    const result = await setProjects({ agentId: props.agent.id, add: changes.value.add, remove: changes.value.remove })
    const failed = (result?.data?.setAgentProjects.results ?? []).filter(entry => !entry.ok)

    if (failed.length) {
      rowErrors.value = Object.fromEntries(failed.map(entry => [entry.projectId, entry.message ?? entry.code ?? '']))
      toast.add({ title: t('agents.projects.failed'), color: 'warning' })
    } else {
      toast.add({ title: t('agents.projects.saved'), color: 'success' })
    }
  } catch {
    // Reported by the api plugin; the ticks stay as they are.
  } finally {
    saving.value = false
  }
}
</script>

<template>
  <section class="wa-stack wa-gap-m">
    <h2 class="wa-heading-m">
      {{ t('agents.projects.title') }}
    </h2>
    <AgentProjectList
      :model-value="selected"
      :projects="projects"
      :errors="rowErrors"
      :label="t('agents.projects.title')"
      :disabled="saving"
      @update:model-value="onSelect"
    />
    <p class="projects-hint">
      {{ t('agents.projects.hint') }}
    </p>
    <div
      class="projects-summary"
      aria-live="polite"
    >
      <p v-if="changes.add.length">
        {{ t('agents.projects.added', { list: names(changes.add) }) }}
      </p>
      <p v-if="changes.remove.length">
        {{ t('agents.projects.removed', { list: names(changes.remove), name: agent.name }) }}
      </p>
    </div>
    <div>
      <wa-button
        variant="brand"
        :disabled="!dirty"
        :loading="saving"
        data-help="agent.set-projects"
        @click="save"
      >
        {{ t('agents.projects.save') }}
      </wa-button>
    </div>
  </section>
</template>

<style scoped>
.projects-hint {
  margin: 0;
  color: var(--wa-color-text-quiet);
  font-size: var(--wa-font-size-s);
}

.projects-summary p {
  margin: 0;
}
</style>
