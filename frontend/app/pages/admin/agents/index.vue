<script setup lang="ts">
import { useMutation, useQuery } from '@vue/apollo-composable'
import type { AgentsQuery, AgentTemplatesQuery } from '~/graphql/generated/graphql'
import {
  agentSharedRulesQuery,
  agentsQuery,
  agentTemplatesQuery,
  deactivateAgentMutation,
  deleteAgentTemplateMutation,
  manageableProjectsQuery,
  reactivateAgentMutation,
  resetAgentTemplateMutation,
  updateAgentSharedRulesMutation
} from '~/graphql/agents'
import { AGENT_TABS, parseAgentTab, type AgentTab } from '~/utils/agents'
import { formatDateTime } from '~/utils/dates'

/**
 * Administration → Agenten (docs/ux-agenten.md 3, 4, 6, 8, 9, 10): four tabs (Agenten, Vorlagen, Gemeinsame Regeln,
 * Agent einsetzen) in the query `?tab=`. The button in the header makes what the open tab lists (rule 8). `?create=1`
 * opens the dialog «Agent anlegen» (`&project=` with that project ticked), the link from Projekt → Mitglieder.
 */
type Agent = AgentsQuery['agents'][number]
type Template = AgentTemplatesQuery['agentTemplates'][number]

const { t, localeProperties } = useI18n()
const toast = useToast()
const route = useRoute()
const language = computed(() => localeProperties.value.language ?? 'de-CH')

useHead({ title: () => t('agents.title') })

const tab = computed<AgentTab>(() => parseAgentTab(route.query.tab))

const { result: agentsResult, loading: agentsLoading, error: agentsError, refetch: refetchAgents } = useQuery(agentsQuery, null, { fetchPolicy: 'cache-and-network' })
const { result: templatesResult } = useQuery(agentTemplatesQuery, null, { fetchPolicy: 'cache-and-network' })
const { result: projectsResult } = useQuery(manageableProjectsQuery, null, { fetchPolicy: 'cache-and-network' })
const { result: rulesResult } = useQuery(agentSharedRulesQuery, null, { fetchPolicy: 'cache-and-network' })

const agents = computed(() => agentsResult.value?.agents ?? [])
const templates = computed(() => templatesResult.value?.agentTemplates ?? [])
const models = computed(() => agentsResult.value?.agentModels ?? templatesResult.value?.agentModels ?? [])
const projects = computed(() => (projectsResult.value?.projects ?? [])
  .filter(project => project.viewerRights.includes('MEMBERS_MANAGE') && !project.archivedAt)
  .map(project => ({ id: project.id, name: project.name })))
const activeCount = computed(() => agents.value.filter(agent => agent.isActive).length)

function show(next: AgentTab): void {
  void navigateTo({ path: '/admin/agents', query: next === 'agents' ? {} : { tab: next } })
}

function onTab(event: Event): void {
  const name = (event as CustomEvent<{ name: string }>).detail?.name
  const next = AGENT_TABS.find(entry => entry === name)

  if (next && next !== tab.value) {
    show(next)
  }
}

// ─── Create ──────────────────────────────────────────────────────

const creating = ref<{ template: Template | null, projectIds: string[] } | null>(null)
const newId = ref<string | null>(null)

function startCreate(template: Template | null = null, projectIds: string[] = []): void {
  creating.value = { template, projectIds }
}

// The link from Projekt → Mitglieder: open the dialog once, with the project, and take the query away.
const fromMembers = route.query.create === '1' ? String(route.query.project ?? '') : null
const returnTo = ref<{ id: string, name: string } | null>(null)

onMounted(() => {
  if (route.query.create === '1') {
    startCreate(null, fromMembers ? [fromMembers] : [])
    void navigateTo({ path: '/admin/agents', query: {} }, { replace: true })
  }
})

function onCreated(agent: { id: string, name: string }): void {
  newId.value = agent.id
  setTimeout(() => (newId.value = null), 3000)
  const project = fromMembers ? projects.value.find(entry => entry.id === fromMembers) : null

  toast.add({
    title: t('agents.new.created', { name: agent.name }),
    color: 'success',
    action: project
      ? { label: t('agents.new.backToProject', { project: project.name }), run: () => navigateTo(`/projects/${project.id}/members`) }
      : { label: t('agents.new.showPersona'), run: () => navigateTo(`/admin/agents/${agent.id}`) }
  })
  returnTo.value = project ?? null
}

// ─── Deactivate and reactivate ───────────────────────────────────

const options = { refetchQueries: 'active' as const, awaitRefetchQueries: true }
const { mutate: deactivate } = useMutation(deactivateAgentMutation, options)
const { mutate: reactivate } = useMutation(reactivateAgentMutation, options)
const deactivating = ref<Agent | null>(null)

const deactivateText = computed(() => {
  const agent = deactivating.value

  return agent
    ? [
        t('agents.deactivate.text'),
        t('agents.deactivate.tokens', { count: agent.apiTokens.length }, agent.apiTokens.length),
        t('agents.deactivate.projects', { count: agent.projects.length }, agent.projects.length)
      ].join(' ')
    : ''
})

async function confirmDeactivate(): Promise<void> {
  const agent = deactivating.value

  if (agent) {
    await deactivate({ agentId: agent.id })
    toast.add({ title: t('agents.deactivate.done', { name: agent.name }), color: 'success' })
  }
}

async function doReactivate(agent: Agent): Promise<void> {
  await reactivate({ agentId: agent.id })
  toast.add({ title: t('agents.reactivated', { name: agent.name }), color: 'success' })
}

// ─── Templates ───────────────────────────────────────────────────

const { mutate: resetTemplate } = useMutation(resetAgentTemplateMutation, options)
const { mutate: deleteTemplate } = useMutation(deleteAgentTemplateMutation, options)
const resetting = ref<Template | null>(null)
const deleting = ref<Template | null>(null)

async function confirmReset(): Promise<void> {
  if (resetting.value) {
    await resetTemplate({ id: resetting.value.id })
    toast.add({ title: t('agents.templates.resetDone', { name: resetting.value.name }), color: 'success' })
  }
}

async function confirmDelete(): Promise<void> {
  if (deleting.value) {
    await deleteTemplate({ id: deleting.value.id })
    toast.add({ title: t('agents.templates.deleted', { name: deleting.value.name }), color: 'success' })
  }
}

// ─── Shared rules ────────────────────────────────────────────────

const { mutate: saveRules } = useMutation(updateAgentSharedRulesMutation, options)
const rules = reactive<{ instructions: Record<string, unknown> | null, startPrompt: string }>({ instructions: null, startPrompt: '' })
const savedRules = ref(JSON.stringify([null, '']))
const savingRules = ref(false)
const { errors: ruleErrors, run: runRules } = useGraphqlForm()

function ruleSnapshot(): string {
  return JSON.stringify([rules.instructions, rules.startPrompt])
}

watch(() => rulesResult.value?.agentSharedRules, (current) => {
  if (current && ruleSnapshot() === savedRules.value) {
    rules.instructions = (current.instructions as Record<string, unknown> | null) ?? null
    rules.startPrompt = current.startPrompt
    savedRules.value = ruleSnapshot()
  }
}, { immediate: true })

const rulesDirty = computed(() => ruleSnapshot() !== savedRules.value)
const unsaved = useUnsavedChanges(() => rulesDirty.value)

async function submitRules(): Promise<void> {
  savingRules.value = true

  try {
    const result = await runRules(() => saveRules({ input: { instructions: rules.instructions, startPrompt: rules.startPrompt } }))

    if (result) {
      savedRules.value = ruleSnapshot()
      toast.add({ title: t('agents.rules.saved'), color: 'success' })
    }
  } finally {
    savingRules.value = false
  }
}

const lastChanged = computed(() => {
  const current = rulesResult.value?.agentSharedRules

  return current?.updatedAt && current.updatedBy
    ? t('agents.rules.lastChanged', { date: formatDateTime(current.updatedAt, language.value), name: current.updatedBy.name })
    : null
})

// ─── Commands, header ────────────────────────────────────────────

useCommands(() => [
  { id: 'agents-create', label: t('agents.commands.create'), icon: 'robot', group: 'action', run: () => startCreate() },
  { id: 'agents-template-create', label: t('agents.commands.createTemplate'), icon: 'plus', group: 'action', run: () => { void navigateTo('/admin/agents/templates/new') } },
  { id: 'agents-rules', label: t('agents.commands.rules'), icon: 'scale-balanced', group: 'action', run: () => show('rules') },
  { id: 'agents-launch', label: t('agents.commands.launch'), icon: 'terminal', group: 'action', run: () => show('launch') }
])

const headerAction = computed(() => (tab.value === 'agents' ? 'agent' : tab.value === 'templates' ? 'template' : null))
</script>

<template>
  <PageFrame
    :title="t('agents.title')"
    :breadcrumbs="[{ label: t('nav.admin') }, { label: t('agents.title') }]"
    :description="t('agents.intro')"
  >
    <template #actions>
      <wa-button
        v-if="headerAction === 'agent'"
        variant="brand"
        @click="startCreate()"
      >
        <wa-icon
          slot="start"
          name="plus"
        ></wa-icon>
        {{ t('agents.create') }}
      </wa-button>
      <wa-button
        v-else-if="headerAction === 'template'"
        variant="brand"
        @click="navigateTo('/admin/agents/templates/new')"
      >
        <wa-icon
          slot="start"
          name="plus"
        ></wa-icon>
        {{ t('agents.templates.createNew') }}
      </wa-button>
    </template>

    <wa-tab-group
      :active="tab"
      :aria-label="t('agents.tabsLabel')"
      @wa-tab-show="onTab"
    >
      <wa-tab
        slot="nav"
        panel="agents"
      >
        <TabLabel
          v-if="activeCount > 0"
          :label="t('agents.tabs.agents')"
          :count="activeCount"
        />
        <template v-else>
          {{ t('agents.tabs.agents') }}
        </template>
      </wa-tab>
      <wa-tab
        slot="nav"
        panel="templates"
      >
        <TabLabel
          v-if="templates.length > 0"
          :label="t('agents.tabs.templates')"
          :count="templates.length"
        />
        <template v-else>
          {{ t('agents.tabs.templates') }}
        </template>
      </wa-tab>
      <wa-tab
        slot="nav"
        panel="rules"
      >
        {{ t('agents.tabs.rules') }}
      </wa-tab>
      <wa-tab
        slot="nav"
        panel="launch"
      >
        {{ t('agents.tabs.launch') }}
      </wa-tab>

      <wa-tab-panel name="agents">
        <template v-if="tab === 'agents'">
          <div
            v-if="agentsLoading && !agents.length"
            class="wa-stack wa-gap-s"
            :aria-busy="true"
          >
            <wa-skeleton
              v-for="n in 3"
              :key="n"
              class="agents-skeleton"
            ></wa-skeleton>
          </div>
          <AppCallout
            v-else-if="agentsError && !agents.length"
            variant="danger"
            :description="t('agents.loadError')"
          >
            <wa-button
              size="s"
              variant="neutral"
              appearance="outlined"
              @click="refetchAgents()"
            >
              {{ t('agents.retry') }}
            </wa-button>
          </AppCallout>
          <AgentList
            v-else
            :agents="agents"
            :templates="templates"
            :new-id="newId"
            @create="startCreate($event)"
            @deactivate="deactivating = $event"
            @reactivate="doReactivate"
          />
        </template>
      </wa-tab-panel>

      <wa-tab-panel name="templates">
        <div
          v-if="tab === 'templates'"
          class="wa-stack wa-gap-m"
        >
          <p class="agents-quiet">
            {{ t('agents.templates.intro') }}
          </p>
          <div class="agents-cards">
            <AgentTemplateCard
              v-for="template in templates"
              :key="template.id"
              :template="template"
              @use="startCreate($event)"
              @edit="navigateTo(`/admin/agents/templates/${$event.id}`)"
              @duplicate="navigateTo(`/admin/agents/templates/new?copy=${$event.id}`)"
              @reset="resetting = $event"
              @delete="deleting = $event"
            />
          </div>
          <div>
            <wa-button
              appearance="plain"
              variant="neutral"
              size="s"
              @click="navigateTo('/admin/agents/templates/new')"
            >
              <wa-icon
                slot="start"
                name="plus"
              ></wa-icon>
              {{ t('agents.templates.createNew') }}
            </wa-button>
          </div>
        </div>
      </wa-tab-panel>

      <wa-tab-panel name="rules">
        <form
          v-if="tab === 'rules'"
          class="wa-stack wa-gap-m agents-rules"
          @submit.prevent="submitRules"
        >
          <p class="agents-quiet">
            {{ t('agents.rules.intro') }}
          </p>
          <FormField
            :label="t('agents.rules.instructions')"
            :error="ruleErrors.instructions"
          >
            <RichTextEditor
              v-model="rules.instructions"
              profile="document"
            />
          </FormField>
          <p
            v-if="lastChanged"
            class="agents-quiet"
          >
            {{ lastChanged }}
          </p>
          <FormTextarea
            v-model="rules.startPrompt"
            :label="t('agents.rules.startPrompt')"
            :hint="t('agents.rules.startPromptHint')"
            :error="ruleErrors.startPrompt"
            rows="3"
            maxlength="500"
          />
          <div>
            <wa-button
              type="submit"
              variant="brand"
              :disabled="!rulesDirty"
              :loading="savingRules"
            >
              {{ t('agents.rules.save') }}
            </wa-button>
          </div>
        </form>
      </wa-tab-panel>

      <wa-tab-panel name="launch">
        <AgentLaunchSteps
          v-if="tab === 'launch'"
          :agents="agents"
          @create="startCreate()"
        />
      </wa-tab-panel>
    </wa-tab-group>

    <AgentCreateDialog
      :open="creating !== null"
      :templates="templates"
      :agents="agents"
      :models="models"
      :projects="projects"
      :template="creating?.template ?? null"
      :project-ids="creating?.projectIds"
      @close="creating = null"
      @created="onCreated"
    />
    <ConfirmModal
      :open="deactivating !== null"
      :title="t('agents.deactivate.title')"
      :description="deactivateText"
      :confirm-label="t('agents.deactivate.confirm')"
      requires-password
      :action="confirmDeactivate"
      @close="deactivating = null"
    />
    <ConfirmModal
      :open="resetting !== null"
      :title="t('agents.templates.reset')"
      :description="t('agents.templates.resetConfirm')"
      :confirm-label="t('agents.templates.resetNow')"
      :action="confirmReset"
      @close="resetting = null"
    />
    <ConfirmModal
      :open="deleting !== null"
      :title="t('agents.templates.deleteTitle')"
      :description="t('agents.templates.deleteText')"
      :confirm-label="t('agents.templates.deleteConfirm')"
      :action="confirmDelete"
      @close="deleting = null"
    />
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
.agents-skeleton {
  block-size: 4rem;
}

.agents-quiet {
  margin: 0;
  color: var(--wa-color-text-quiet);
}

.agents-cards {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(16rem, 1fr));
  gap: var(--wa-space-m);
}

.agents-rules {
  max-inline-size: 48rem;
}
</style>
