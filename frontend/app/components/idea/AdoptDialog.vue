<script setup lang="ts">
import { helpDone } from '~/utils/help-done'
import { useMutation, useQuery } from '@vue/apollo-composable'
import type { FormSelectItem } from '~/components/form/Select.vue'
import { manageableProjectsQuery } from '~/graphql/agents'
import type { AdoptIdeaMutation } from '~/graphql/generated/graphql'
import { adoptIdeaMutation } from '~/graphql/ideas'
import { templatesQuery } from '~/graphql/labels'
import { countsText, newCounts, readPlan } from '~/utils/assistant'

/**
 * Adopting a proposal of an agent (docs/ux-agenten.md 14.3): one dialog with the name of the new project (kind
 * PROJECT), the preview of what comes in and who becomes what. A proposal for a new project may go into an existing
 * project instead, where the person may import (Auftrag 121 I-1). A new project whose draft has no labels can take those
 * of a template (Auftrag 147). On opening the server checks the draft once more (dry
 * run): is it no longer valid the dialog says so and "Create project" stays locked, the way out is the assistant.
 */
type Result = AdoptIdeaMutation['adoptIdea']

export interface ProposalToAdopt {
  id: string
  title: string
  kind: 'PROJECT' | 'PLAN' | null
  draft: string | null
  project: { id: string, name: string } | null
  author: { name: string, isAgent: boolean }
}

const props = defineProps<{ idea: ProposalToAdopt }>()
const emit = defineEmits<{
  adopted: [result: { projectId: string | null, name: string, created: boolean }]
  assistant: []
}>()
const open = defineModel<boolean>('open', { default: false })

const NEW_PROJECT = 'new'
const FROM_DRAFT = 'draft'

const { t } = useI18n()
const isProject = computed(() => props.idea.kind !== 'PLAN')

/** Where a proposal for a new project goes: a new project (default) or one the person may import into. */
const target = ref(NEW_PROJECT)
const { result: projectsResult } = useQuery(manageableProjectsQuery, null, () => ({ enabled: open.value && isProject.value }))
const projects = computed(() => (projectsResult.value?.projects ?? []).filter(project => !project.archivedAt && project.viewerRights.includes('PLANER_IMPORT')))
const targetItems = computed<FormSelectItem[]>(() => [
  { label: t('ideas.adopt.newProject'), value: NEW_PROJECT },
  ...projects.value.map(project => ({ label: project.name, value: project.id }))
])
const intoProject = computed(() => (isProject.value && target.value !== NEW_PROJECT ? projects.value.find(project => project.id === target.value) ?? null : null))
/** The proposal adds to a project that exists: a plan, or a proposal for a new project put into one. */
const adds = computed(() => !isProject.value || intoProject.value !== null)
const createsProject = computed(() => isProject.value && intoProject.value === null)
const document = computed(() => readPlan(props.idea.draft))

/** The labels of a new project: those of the draft, or of a template when the draft has none. */
const labelSource = ref(FROM_DRAFT)
const draftLabelCount = computed(() => document.value?.project.labels?.length ?? 0)
const { result: templatesResult } = useQuery(templatesQuery, null, () => ({ enabled: open.value && createsProject.value && draftLabelCount.value === 0 }))
const templates = computed(() => templatesResult.value?.templates ?? [])
const labelItems = computed<FormSelectItem[]>(() => [
  { label: t('ideas.adopt.labelsDraft'), value: FROM_DRAFT },
  ...templates.value.map(entry => ({ label: entry.name, value: entry.id }))
])
const template = computed(() => (createsProject.value && draftLabelCount.value === 0 ? templates.value.find(entry => entry.id === labelSource.value) ?? null : null))
/** The preview names the labels of the tasks as the new project will. */
const shownDocument = computed(() => (document.value && template.value
  ? { ...document.value, project: { ...document.value.project, labels: template.value.labels.map(label => ({ key: label.key, names: Object.fromEntries(label.names.map(entry => [entry.locale.toLowerCase(), entry.name])), color: label.color })) } }
  : document.value))
const counts = computed(() => (document.value ? countsText(newCounts(document.value), (kind, count) => t(`assistant.counts.${kind}`, { count }, count)) : null))

/** Who becomes what: the adopting person owns a new project; the author joins it (an agent with the role Agent). */
const roles = computed(() => {
  if (adds.value) {
    return t('ideas.adopt.rolesPlan')
  }

  return t(props.idea.author.isAgent ? 'ideas.adopt.rolesAgent' : 'ideas.adopt.rolesMember', { name: props.idea.author.name })
})

const name = ref('')
const preview = ref<Result | null>(null)
const checking = ref(false)
const failure = ref<string | null>(null)
const { mutate, loading: adopting } = useMutation(adoptIdeaMutation, { context: { silentErrors: true } })

/** Only the answer to the latest choice counts. */
let latestCheck = 0

async function check() {
  const current = ++latestCheck

  preview.value = null
  failure.value = null
  checking.value = true

  try {
    const response = await mutate({ id: props.idea.id, projectId: intoProject.value?.id ?? null, projectName: createsProject.value ? name.value.trim() || null : null, templateId: template.value?.id ?? null, dryRun: true })

    if (current === latestCheck) {
      preview.value = response?.data?.adoptIdea ?? null
    }
  } catch {
    if (current === latestCheck) {
      failure.value = t('ideas.adopt.checkFailed')
    }
  } finally {
    if (current === latestCheck) {
      checking.value = false
    }
  }
}

watch(open, (value) => {
  if (value) {
    target.value = NEW_PROJECT
    labelSource.value = FROM_DRAFT
    name.value = document.value?.project.name?.trim() || props.idea.title
    void check()
  }
}, { immediate: true })

watch([target, labelSource], () => {
  if (open.value) {
    void check()
  }
})

const errors = computed(() => preview.value?.errors ?? [])
const canAdopt = computed(() => !checking.value && !adopting.value && preview.value !== null && preview.value.ok && (!createsProject.value || name.value.trim().length >= 2))

async function adopt() {
  failure.value = null

  try {
    const response = await mutate({ id: props.idea.id, projectId: intoProject.value?.id ?? null, projectName: createsProject.value ? name.value.trim() : null, templateId: template.value?.id ?? null, dryRun: false })
    const result = response?.data?.adoptIdea

    if (result?.ok) {
      if (template.value) {
        helpDone('idea.adoptLabels')
      }
      open.value = false
      emit('adopted', { projectId: result.projectId ?? intoProject.value?.id ?? props.idea.project?.id ?? null, name: createsProject.value ? name.value.trim() : (intoProject.value?.name ?? props.idea.project?.name ?? ''), created: createsProject.value })
    } else {
      preview.value = result ?? null
    }
  } catch {
    failure.value = t('ideas.adopt.failed')
  }
}
</script>

<template>
  <AppDialog
    v-model:open="open"
    :label="createsProject ? t('ideas.adopt.titleProject') : t('ideas.adopt.titlePlan')"
  >
    <div class="wa-stack wa-gap-m adopt">
      <FormSelect
        v-if="isProject && projects.length"
        v-model="target"
        :items="targetItems"
        :label="t('ideas.adopt.targetLabel')"
        :hint="t('ideas.adopt.targetHint')"
        data-testid="adopt-target"
      />
      <FormInput
        v-if="createsProject"
        v-model="name"
        :label="t('ideas.adopt.name')"
        :hint="t('ideas.adopt.nameHint')"
        required
      />
      <p
        v-else
        class="adopt-quiet"
      >
        {{ t('ideas.adopt.target', { project: intoProject?.name ?? idea.project?.name ?? '' }) }}
      </p>
      <template v-if="createsProject">
        <p
          v-if="draftLabelCount"
          class="adopt-quiet"
        >
          {{ t('ideas.adopt.labelsFromDraft', { count: draftLabelCount }) }}
        </p>
        <FormSelect
          v-else-if="templates.length"
          v-model="labelSource"
          :items="labelItems"
          :label="t('ideas.adopt.labelsLabel')"
          :hint="t('ideas.adopt.labelsHint')"
          data-help="idea.adoptLabels"
          data-testid="adopt-labels"
        />
        <TaskLabels
          v-if="template"
          :labels="template.labels.map((label, position) => ({ id: label.key, name: label.name, color: label.color, position }))"
        />
      </template>

      <LoadingState
        v-if="checking"
      />

      <AppCallout
        v-if="errors.length"
        variant="danger"
        :title="t('ideas.adopt.invalid')"
      >
        <ul class="adopt-list">
          <li
            v-for="(item, index) in errors"
            :key="index"
          >
            {{ item.message }}
          </li>
        </ul>
        <p>{{ t('ideas.adopt.invalidHint') }}</p>
        <wa-button
          size="small"
          variant="neutral"
          appearance="outlined"
          @click="emit('assistant')"
        >
          <wa-icon
            slot="start"
            name="wand-magic-sparkles"
          ></wa-icon>
          {{ t('ideas.adjust') }}
        </wa-button>
      </AppCallout>
      <AppCallout
        v-if="failure"
        variant="danger"
        :description="failure"
      />

      <template v-if="shownDocument && !errors.length">
        <p
          v-if="counts"
          class="adopt-quiet"
        >
          {{ t('ideas.draftCounts', { list: counts }) }}
        </p>
        <div class="adopt-preview">
          <PlanerTree
            :document="shownDocument"
            :changes="preview?.changes ?? []"
          />
        </div>
        <p>
          {{ roles }}
        </p>
      </template>
    </div>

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
        :loading="adopting"
        :disabled="!canAdopt"
        @click="adopt"
      >
        {{ createsProject ? t('ideas.adopt.confirmProject') : t('ideas.adopt.confirmPlan') }}
      </wa-button>
    </template>
  </AppDialog>
</template>

<style scoped>
.adopt-quiet {
  margin: 0;
  color: var(--wa-color-text-quiet);
}

.adopt-preview {
  max-block-size: 50vh;
  overflow-y: auto;
}

.adopt-list {
  margin: 0;
  padding-inline-start: var(--wa-space-l);
}
</style>
