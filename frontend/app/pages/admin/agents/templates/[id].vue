<script setup lang="ts">
import { useMutation, useQuery } from '@vue/apollo-composable'
import type { PersonaValues } from '~/components/agent/PersonaForm.vue'
import {
  agentTemplateQuery,
  agentTemplatesModelsQuery,
  deleteAgentTemplateMutation,
  resetAgentTemplateMutation,
  upsertAgentTemplateMutation
} from '~/graphql/agents'

/**
 * Edit a template, or make a new one (`/admin/agents/templates/new`, with `?copy=<id>` as a copy of another) (docs/
 * ux-agenten.md 8.2). The same form as the persona of an agent, with the description that stands on the card. Reset
 * (shipped templates) and delete (own ones) ask in the page, not in a dialog.
 */
const { t } = useI18n()
const toast = useToast()
const route = useRoute()

const isNew = computed(() => route.params.id === 'new')
const sourceId = computed(() => (isNew.value ? (route.query.copy ? String(route.query.copy) : null) : String(route.params.id)))

const { result, loading } = useQuery(agentTemplateQuery, () => ({ id: sourceId.value ?? '' }), () => ({ enabled: sourceId.value !== null, fetchPolicy: 'cache-and-network' }))
const { result: modelsResult } = useQuery(agentTemplatesModelsQuery, null, { fetchPolicy: 'cache-first' })

const template = computed(() => result.value?.agentTemplate ?? null)
const models = computed(() => result.value?.agentModels ?? modelsResult.value?.agentModels ?? [])

useHead({ title: () => (isNew.value ? t('agents.templates.newTitle') : template.value?.name ?? t('agents.templates.edit')) })

const values = ref<PersonaValues>({ name: '', roleLabel: '', defaultModel: '', instructions: null, startPrompt: '', description: '' })
const saved = ref('')
const loadedKey = ref<string | null>(null)
const { errors, run } = useGraphqlForm()
const saving = ref(false)
const { mutate: upsert } = useMutation(upsertAgentTemplateMutation, { refetchQueries: 'active', awaitRefetchQueries: true })
const { mutate: reset } = useMutation(resetAgentTemplateMutation, { refetchQueries: 'active', awaitRefetchQueries: true })
const { mutate: remove } = useMutation(deleteAgentTemplateMutation, { refetchQueries: 'active', awaitRefetchQueries: true })

const snapshot = (entry: PersonaValues): string => JSON.stringify([entry.name, entry.roleLabel, entry.description, entry.defaultModel, entry.instructions])

watch([template, models], () => {
  const key = `${route.params.id}:${route.query.copy ?? ''}`

  if (loadedKey.value === key && snapshot(values.value) !== saved.value) {
    return
  }

  if (sourceId.value !== null && !template.value) {
    return
  }
  const source = template.value

  values.value = {
    name: source ? (isNew.value ? t('agents.templates.copyName', { name: source.name }) : source.name) : '',
    roleLabel: source?.roleLabel ?? '',
    description: source?.description ?? '',
    defaultModel: source?.defaultModel ?? models.value[0] ?? '',
    instructions: (source?.instructions as Record<string, unknown> | null) ?? null,
    startPrompt: ''
  }
  // A copy counts as changed: it is not saved yet.
  saved.value = isNew.value && source ? '' : snapshot(values.value)
  loadedKey.value = key
}, { immediate: true })

const dirty = computed(() => snapshot(values.value) !== saved.value)
const unsaved = useUnsavedChanges(() => dirty.value)

async function submit(): Promise<void> {
  saving.value = true

  try {
    const entry = values.value
    const result = await run(() => upsert({
      id: isNew.value ? null : String(route.params.id),
      input: {
        name: entry.name.trim(),
        roleLabel: entry.roleLabel.trim() || null,
        description: entry.description.trim(),
        instructions: entry.instructions,
        defaultModel: entry.defaultModel
      }
    }))
    const saved_ = result?.data?.upsertAgentTemplate

    if (saved_) {
      saved.value = snapshot(entry)
      toast.add({ title: t('agents.templates.saved'), color: 'success' })
      await navigateTo(`/admin/agents?tab=templates`)
    }
  } finally {
    saving.value = false
  }
}

// ─── Reset and delete: the question is in the page ───────────────

const asking = ref<'reset' | 'delete' | null>(null)
const working = ref(false)

async function confirmAsk(): Promise<void> {
  const kind = asking.value
  const current = template.value

  if (!kind || !current || working.value) {
    return
  }
  working.value = true

  try {
    if (kind === 'reset') {
      await reset({ id: current.id })
      toast.add({ title: t('agents.templates.resetDone', { name: current.name }), color: 'success' })
      loadedKey.value = null
      asking.value = null
    } else {
      await remove({ id: current.id })
      toast.add({ title: t('agents.templates.deleted', { name: current.name }), color: 'success' })
      saved.value = snapshot(values.value)
      await navigateTo('/admin/agents?tab=templates')
    }
  } catch {
    // Reported by the api plugin; the question stays.
  } finally {
    working.value = false
  }
}
</script>

<template>
  <PageFrame
    :title="isNew ? t('agents.templates.newTitle') : template?.name ?? t('agents.templates.edit')"
    :breadcrumbs="[{ label: t('nav.admin') }, { label: t('agents.title'), to: '/admin/agents' }, { label: t('agents.tabs.templates'), to: '/admin/agents?tab=templates' }, { label: isNew ? t('agents.templates.newTitle') : template?.name ?? '…' }]"
    :description="t('agents.templates.effectHint')"
  >
    <wa-skeleton
      v-if="loading && sourceId !== null && !template"
      class="template-skeleton"
    ></wa-skeleton>
    <EmptyState
      v-else-if="sourceId !== null && !template"
      icon="robot"
      :title="t('agents.templates.notFound')"
    />
    <div
      v-else
      class="wa-stack wa-gap-l template-page"
    >
      <form
        class="wa-stack wa-gap-m"
        @submit.prevent="submit"
      >
        <AgentPersonaForm
          v-model="values"
          kind="template"
          :models="models"
          :errors="errors"
        />
        <div class="wa-cluster wa-gap-s">
          <wa-button
            type="submit"
            variant="brand"
            :disabled="!dirty"
            :loading="saving"
          >
            {{ t('agents.templates.save') }}
          </wa-button>
          <wa-button
            v-if="!isNew && template?.isBuiltin && template.isModified && asking === null"
            variant="neutral"
            appearance="outlined"
            @click="asking = 'reset'"
          >
            {{ t('agents.templates.reset') }}
          </wa-button>
          <wa-button
            v-if="!isNew && template && !template.isBuiltin && asking === null"
            variant="danger"
            appearance="outlined"
            @click="asking = 'delete'"
          >
            {{ t('agents.templates.delete') }}
          </wa-button>
        </div>
      </form>

      <div
        v-if="asking"
        class="wa-stack wa-gap-s template-ask"
        role="group"
        :aria-label="asking === 'reset' ? t('agents.templates.reset') : t('agents.templates.deleteTitle')"
      >
        <p>{{ asking === 'reset' ? t('agents.templates.resetConfirm') : t('agents.templates.deleteText') }}</p>
        <div class="wa-cluster wa-gap-s">
          <wa-button
            variant="neutral"
            appearance="outlined"
            autofocus
            @click="asking = null"
          >
            {{ t('common.cancel') }}
          </wa-button>
          <wa-button
            :variant="asking === 'delete' ? 'danger' : 'brand'"
            :loading="working"
            @click="confirmAsk"
          >
            {{ asking === 'reset' ? t('agents.templates.resetNow') : t('agents.templates.deleteConfirm') }}
          </wa-button>
        </div>
      </div>
    </div>

    <ConfirmModal
      :open="unsaved.open.value"
      :title="t('agents.persona.discard')"
      :description="t('agents.persona.discardText')"
      :confirm-label="t('agents.persona.discardConfirm')"
      :action="unsaved.confirm"
      @close="unsaved.stay"
    />
  </PageFrame>
</template>

<style scoped>
.template-page {
  max-inline-size: 48rem;
}

.template-skeleton {
  block-size: 12rem;
}

.template-ask {
  padding: var(--wa-space-m);
  border: var(--wa-border-width-s) var(--wa-border-style) var(--wa-color-surface-border);
  border-radius: var(--wa-border-radius-m);
}

.template-ask p {
  margin: 0;
}
</style>
