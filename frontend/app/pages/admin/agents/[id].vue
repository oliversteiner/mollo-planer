<script setup lang="ts">
import { useMutation, useQuery } from '@vue/apollo-composable'
import {
  agentQuery,
  deactivateAgentMutation,
  manageableProjectsQuery,
  reactivateAgentMutation,
  updateAgentProfileMutation
} from '~/graphql/agents'
import type { PersonaValues } from '~/components/agent/PersonaForm.vue'
import { launchCommand } from '~/utils/agents'
import { formatDate } from '~/utils/dates'

/**
 * The page of one agent (docs/ux-agenten.md 7): head with identifier and launch command, then the sections Persona,
 * Projekte, Zugänge and Deaktivieren. Each section saves on its own; leaving with unsaved changes asks first.
 */
const { t, localeProperties } = useI18n()
const toast = useToast()
const route = useRoute()
const language = computed(() => localeProperties.value.language ?? 'de-CH')
const id = computed(() => String(route.params.id))

const { result, loading } = useQuery(agentQuery, () => ({ id: id.value }), { fetchPolicy: 'cache-and-network' })
const { result: projectsResult } = useQuery(manageableProjectsQuery, null, { fetchPolicy: 'cache-and-network' })

const agent = computed(() => result.value?.agent ?? null)
const models = computed(() => result.value?.agentModels ?? [])
const templates = computed(() => result.value?.agentTemplates ?? [])
const projects = computed(() => (projectsResult.value?.projects ?? [])
  .filter(project => project.viewerRights.includes('MEMBERS_MANAGE') && !project.archivedAt)
  .map(project => ({ id: project.id, name: project.name })))

useHead({ title: () => agent.value?.name ?? t('agents.title') })

// ─── Persona ─────────────────────────────────────────────────────

function toValues(source: NonNullable<typeof agent.value>): PersonaValues {
  return {
    name: source.name,
    roleLabel: source.roleLabel ?? '',
    defaultModel: source.defaultModel ?? models.value[0] ?? '',
    instructions: (source.instructions as Record<string, unknown> | null) ?? null,
    startPrompt: source.startPrompt ?? '',
    description: ''
  }
}

const persona = ref<PersonaValues>({ name: '', roleLabel: '', defaultModel: '', instructions: null, startPrompt: '', description: '' })
const savedPersona = ref('')
const loadedId = ref<string | null>(null)
const savingPersona = ref(false)
const { errors: personaErrors, run: runPersona } = useGraphqlForm()
const { mutate: updateProfile } = useMutation(updateAgentProfileMutation)

const snapshot = (values: PersonaValues): string => JSON.stringify([values.name, values.roleLabel, values.defaultModel, values.instructions, values.startPrompt])

// The form takes over what the server says when another agent comes in or as long as nothing was changed by hand.
watch(agent, (current) => {
  if (!current) {
    return
  }

  if (loadedId.value !== current.id || snapshot(persona.value) === savedPersona.value) {
    persona.value = toValues(current)
    savedPersona.value = snapshot(persona.value)
    loadedId.value = current.id
  }
}, { immediate: true })

const personaDirty = computed(() => snapshot(persona.value) !== savedPersona.value)

async function savePersona(savedMessageKey = 'agents.persona.saved', savedMessageParams: Record<string, string> = {}): Promise<void> {
  if (!agent.value) {
    return
  }
  savingPersona.value = true

  try {
    const values = persona.value
    const result = await runPersona(() => updateProfile({
      agentId: agent.value!.id,
      input: {
        name: values.name.trim(),
        roleLabel: values.roleLabel.trim() || null,
        defaultModel: values.defaultModel,
        instructions: values.instructions,
        startPrompt: values.startPrompt.trim() || null,
        // Only when a template was taken over: a missing field stays as it is, null would empty the origin.
        ...(pendingTemplateId.value ? { templateId: pendingTemplateId.value } : {})
      }
    }))

    if (result) {
      savedPersona.value = snapshot(values)
      pendingTemplateId.value = null
      toast.add({ title: t(savedMessageKey, savedMessageParams), color: 'success' })
    }
  } finally {
    savingPersona.value = false
  }
}

/** An agent without a persona takes a template over: the fields are filled and saved at once, the same way as «Persona speichern». */
const chosenTemplate = ref<string | null>(null)
const pendingTemplateId = ref<string | null>(null)

async function applyTemplate(): Promise<void> {
  const template = templates.value.find(entry => entry.id === chosenTemplate.value) ?? templates.value[0]

  if (!template) {
    return
  }
  persona.value = {
    ...persona.value,
    roleLabel: template.roleLabel ?? '',
    defaultModel: template.defaultModel || persona.value.defaultModel,
    instructions: (template.instructions as Record<string, unknown> | null) ?? null
  }
  pendingTemplateId.value = template.id
  // If saving fails, the form stays filled (and the notice stays); «Persona speichern» tries again with the template.
  await savePersona('agents.persona.applied', { name: template.name })
}

const templateItems = computed(() => templates.value.map(template => ({ label: template.name, value: template.id })))

// ─── Projects, unsaved changes ───────────────────────────────────

const projectsDirty = ref(false)
const accessSection = ref<{ showsToken: boolean } | null>(null)
const unsaved = useUnsavedChanges(() => personaDirty.value || projectsDirty.value || accessSection.value?.showsToken === true)

// ─── Deactivate ──────────────────────────────────────────────────

const options = { refetchQueries: 'active' as const, awaitRefetchQueries: true }
const { mutate: deactivate } = useMutation(deactivateAgentMutation, options)
const { mutate: reactivate } = useMutation(reactivateAgentMutation, options)
const asking = ref(false)
const deactivateStep = usePasswordStep()

async function confirmDeactivate(): Promise<void> {
  const current = agent.value

  if (!current || deactivateStep.working) {
    return
  }

  await deactivateStep.run(async () => {
    try {
      await deactivate({ agentId: current.id })
    } catch (failure) {
      return classifyApolloError(failure).fields.password ? NEEDS_PASSWORD : undefined
    }
    asking.value = false
    toast.add({ title: t('agents.deactivate.done', { name: current.name }), color: 'success' })
  })
}

function cancelDeactivate(): void {
  asking.value = false
  deactivateStep.cancel()
}

async function doReactivate(): Promise<void> {
  if (agent.value) {
    await reactivate({ agentId: agent.value.id })
    toast.add({ title: t('agents.reactivated', { name: agent.value.name }), color: 'success' })
  }
}

// ─── Copy ────────────────────────────────────────────────────────

async function copy(text: string, message: string): Promise<void> {
  try {
    await copyToClipboard(text)
    toast.add({ title: message, color: 'success' })
  } catch {
    toast.add({ title: t('help.copyFailed'), color: 'error' })
  }
}

useCommands(() => agent.value
  ? [
      { id: 'agent-copy-launch', label: t('agents.commands.copyLaunch'), icon: 'terminal', group: 'action', run: () => copy(launchCommand(agent.value!.slug), t('agents.launchCopied')) },
      { id: 'agent-create-token', label: t('agents.commands.createToken'), icon: 'key', group: 'action', run: () => { void navigateTo(`/admin/agents/${agent.value!.id}#zugaenge`) } }
    ]
  : [])

const origin = computed(() => {
  const current = agent.value

  if (!current) {
    return ''
  }

  return current.template ? t('agents.origin.template', { template: current.template.name }) : t('agents.origin.none')
})
/** Rule 7: role and short description of the persona (the template's), otherwise what is set on this page. */
const pageDescription = computed(() => {
  const current = agent.value

  if (!current) {
    return ''
  }
  const templateDescription = templates.value.find(entry => entry.id === current.template?.id)?.description
  const text = [current.roleLabel, templateDescription].filter(Boolean).join(' · ')

  return text || t('agents.detail.intro', { name: current.name })
})
const originTip = computed(() => (agent.value?.templateCopiedAt ? t('agents.origin.tooltip', { date: formatDate(agent.value.templateCopiedAt.slice(0, 10), language.value) }) : null))
const originId = useId()
</script>

<template>
  <PageFrame
    :title="agent?.name ?? t('agents.title')"
    :breadcrumbs="[{ label: t('nav.admin') }, { label: t('agents.title'), to: '/admin/agents' }, { label: agent?.name ?? '…' }]"
    :description="agent ? pageDescription : undefined"
  >
    <template
      v-if="agent"
      #title-end
    >
      <UserAvatar
        :name="agent.name"
        :src="agent.user.avatarUrl"
        :is-agent="true"
        size="md"
      />
    </template>

    <LoadingState
      v-if="loading && !agent"
    />
    <EmptyState
      v-else-if="!agent"
      icon="robot"
      :title="t('agents.detail.notFound')"
    >
      <wa-button
        variant="neutral"
        appearance="outlined"
        @click="navigateTo('/admin/agents')"
      >
        {{ t('agents.title') }}
      </wa-button>
    </EmptyState>

    <div
      v-else
      class="wa-stack wa-gap-xl agent-page"
    >
      <div class="wa-stack wa-gap-s">
        <p class="agent-meta">
          {{ t('agents.origin.identifier', { identifier: agent.identifier }) }}
          <wa-button
            appearance="plain"
            variant="neutral"
            size="s"
            @click="copy(agent.identifier, t('agents.id.copied'))"
          >
            <wa-icon
              name="copy"
              :label="t('agents.origin.copyIdentifier')"
            ></wa-icon>
          </wa-button>
          ·
          <span
            :id="originId"
            :tabindex="originTip ? 0 : undefined"
          >{{ origin }}</span>
          <wa-tooltip
            v-if="originTip"
            :for="originId"
          >
            {{ originTip }}
          </wa-tooltip>
          <wa-badge
            v-if="!agent.isActive"
            variant="neutral"
          >
            {{ t('agents.deactivated') }}
          </wa-badge>
        </p>
        <div
          v-if="agent.isActive"
          class="agent-launch"
        >
          <span>{{ t('agents.launchWith', { name: agent.name }) }}</span>
          <div class="agent-command">
            <code>{{ launchCommand(agent.slug) }}</code>
            <wa-button
              appearance="outlined"
              variant="neutral"
              @click="copy(launchCommand(agent.slug), t('agents.launchCopied'))"
            >
              <wa-icon
                name="copy"
                :label="t('agents.launch.copy')"
              ></wa-icon>
            </wa-button>
          </div>
        </div>
        <p
          v-else
          class="agent-meta"
        >
          {{ t('agents.launchDeactivated') }}
        </p>
      </div>

      <form
        class="wa-stack wa-gap-m"
        @submit.prevent="savePersona()"
      >
        <h2 class="wa-heading-m">
          {{ t('agents.persona.title') }}
        </h2>
        <AppCallout
          v-if="!agent.hasProfile"
          variant="warning"
          :description="t('agents.persona.missing')"
        >
          <div class="agent-apply">
            <FormSelect
              :model-value="chosenTemplate ?? templates[0]?.id ?? null"
              :items="templateItems"
              :label="t('agents.persona.template')"
              @update:model-value="chosenTemplate = $event"
            />
            <wa-button
              variant="neutral"
              appearance="outlined"
              @click="applyTemplate"
            >
              {{ t('agents.persona.apply') }}
            </wa-button>
          </div>
        </AppCallout>
        <AgentPersonaForm
          v-model="persona"
          kind="agent"
          :models="models"
          :errors="personaErrors"
        />
        <div>
          <wa-button
            type="submit"
            variant="brand"
            data-help="agent.edit-persona"
            :disabled="!personaDirty"
            :loading="savingPersona"
          >
            {{ t('agents.persona.save') }}
          </wa-button>
        </div>
      </form>

      <wa-divider></wa-divider>
      <AgentProjectsSection
        :agent="agent"
        :projects="projects"
        @dirty="projectsDirty = $event"
      />

      <wa-divider></wa-divider>
      <AgentAccessSection
        ref="accessSection"
        :agent="agent"
      />

      <wa-divider data-zen="hide"></wa-divider>
      <section
        class="wa-stack wa-gap-s"
        data-zen="hide"
      >
        <h2 class="wa-heading-m">
          {{ t('agents.deactivate.title') }}
        </h2>
        <template v-if="agent.isActive">
          <p class="agent-meta">
            {{ t('agents.deactivate.text') }}
          </p>
          <div v-if="!asking">
            <wa-button
              variant="danger"
              appearance="outlined"
              data-help="agent.deactivate"
              @click="asking = true"
            >
              {{ t('agents.deactivate.start') }}
            </wa-button>
          </div>
          <div
            v-else
            class="wa-stack wa-gap-s agent-ask"
            role="group"
            :aria-label="t('agents.deactivate.title')"
          >
            <ul class="agent-ask-list">
              <li>{{ t('agents.deactivate.tokens', { count: agent.apiTokens.length }, agent.apiTokens.length) }}</li>
              <li>{{ t('agents.deactivate.projects', { count: agent.projects.length }, agent.projects.length) }}</li>
            </ul>
            <PasswordConfirmField :step="deactivateStep" />
            <div
              v-if="!deactivateStep.waiting"
              class="wa-cluster wa-gap-s"
            >
              <wa-button
                variant="neutral"
                appearance="outlined"
                autofocus
                @click="cancelDeactivate"
              >
                {{ t('common.cancel') }}
              </wa-button>
              <wa-button
                variant="danger"
                :loading="deactivateStep.working"
                @click="confirmDeactivate"
              >
                {{ t('agents.deactivate.confirm') }}
              </wa-button>
            </div>
          </div>
        </template>
        <template v-else>
          <p class="agent-meta">
            {{ t('agents.reactivateHint') }}
          </p>
          <div>
            <wa-button
              variant="neutral"
              @click="doReactivate"
            >
              {{ t('agents.reactivate') }}
            </wa-button>
          </div>
        </template>
      </section>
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
.agent-page {
  max-inline-size: 48rem;
}

.agent-meta {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: var(--wa-space-xs);
  margin: 0;
  color: var(--wa-color-text-quiet);
  font-size: var(--wa-font-size-s);
}

.agent-launch {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: var(--wa-space-s);
}

.agent-command {
  display: flex;
  flex: 1;
  align-items: center;
  gap: var(--wa-space-xs);
  min-inline-size: 0;
}

.agent-command code {
  flex: 1;
  min-inline-size: 0;
  padding: var(--wa-space-xs) var(--wa-space-s);
  overflow-x: auto;
  background-color: var(--wa-color-surface-lowered);
  border-radius: var(--wa-border-radius-m);
  font-family: var(--wa-font-family-code);
  white-space: nowrap;
}

.agent-apply {
  display: flex;
  flex-wrap: wrap;
  align-items: flex-end;
  gap: var(--wa-space-s);
  margin-block-start: var(--wa-space-s);
}

.agent-ask-list {
  margin: 0;
  padding-inline-start: var(--wa-space-l);
}

@media (max-width: 40em) {
  .agent-launch {
    flex-direction: column;
    align-items: stretch;
  }
}
</style>
