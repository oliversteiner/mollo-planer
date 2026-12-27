<script setup lang="ts">
import { useMutation } from '@vue/apollo-composable'
import type { AgentsQuery, AgentTemplatesQuery } from '~/graphql/generated/graphql'
import { createAgentFullMutation } from '~/graphql/agents'
import { tokenVariableName } from '~/utils/token-store'

/**
 * Dialog «Agent anlegen» (docs/ux-agenten.md 11): one form, no steps. Template (a text with «Ändern» when it was chosen
 * on a card), name, projects (tick boxes, from 7 with a filter), default model and «Zugang gleich hier erzeugen» (off by
 * default: the launch command does that). The persona comes from the template and is changed on the page of the agent.
 * The password is asked for in the dialog (rule R11). With an access made here the dialog shows the token once and
 * stays until it was stored.
 */
type Template = AgentTemplatesQuery['agentTemplates'][number]
type Agent = AgentsQuery['agents'][number]

const props = defineProps<{
  open: boolean
  templates: readonly Template[]
  agents: readonly Agent[]
  models: readonly string[]
  projects: readonly { id: string, name: string }[]
  /** The template chosen on a card; null: none or not from a card. */
  template?: Template | null
  /** Projects ticked from the start (`?project=` from the member page of a project). */
  projectIds?: readonly string[]
}>()

const emit = defineEmits<{
  close: []
  created: [agent: { id: string, name: string }]
}>()

const { t } = useI18n()
const toast = useToast()
const step = usePasswordStep()
const { errors, run } = useGraphqlForm()
const { mutate: createAgent } = useMutation(createAgentFullMutation, { refetchQueries: 'active', awaitRefetchQueries: true })

const NONE = '__none'

const state = reactive({
  templateId: NONE,
  name: '',
  projectIds: [] as string[],
  defaultModel: '',
  createToken: false
})
const choosingTemplate = ref(false)
const token = ref<string | null>(null)
const tokenName = ref('')
const tokenSlug = ref('')

const fromCard = computed(() => props.template !== undefined && props.template !== null)
const currentTemplate = computed(() => props.templates.find(template => template.id === state.templateId) ?? null)
const templateItems = computed(() => [
  { label: t('agents.new.noTemplate'), value: NONE },
  ...props.templates.map(template => ({ label: template.name, value: template.id, description: firstSentence(template.description) || template.roleLabel || undefined }))
])
const modelItems = computed(() => props.models.map(model => ({ label: modelName(model), value: model })))
const sameName = computed(() => {
  const name = state.name.trim().toLocaleLowerCase()

  return name !== '' && props.agents.some(agent => agent.name.toLocaleLowerCase() === name)
})

watch(() => props.open, (open) => {
  if (open) {
    step.cancel()
    errors.value = {}
    token.value = null
    choosingTemplate.value = false
    Object.assign(state, {
      templateId: props.template?.id ?? NONE,
      name: '',
      projectIds: [...(props.projectIds ?? [])],
      defaultModel: props.template?.defaultModel ?? props.models[0] ?? '',
      createToken: false
    })
  }
}, { immediate: true })

// A new template brings its model; a model chosen by hand stays when the template has none that is on offer.
watch(() => state.templateId, () => {
  const model = currentTemplate.value?.defaultModel

  if (model && props.models.includes(model)) {
    state.defaultModel = model
  }
})

/** The dialog must not close while the agent is being made or a token is on screen (it is shown once). */
function keepOpenWhileBusy(event: Event): void {
  if (props.open && (step.working || step.checking || token.value !== null) && event.target === event.currentTarget) {
    event.preventDefault()
  }
}

function onOpenChange(open: boolean): void {
  if (!open && !step.working && !step.checking && token.value === null) {
    step.cancel()
    emit('close')
  }
}

function stored(): void {
  token.value = null
  emit('close')
}

async function copy(text: string): Promise<void> {
  await copyToClipboard(text)
  toast.add({ title: t('claude.copied'), color: 'success' })
}

async function submit(): Promise<void> {
  if (step.working || token.value !== null) {
    return
  }

  await step.run(async () => {
    const input = {
      name: state.name.trim(),
      templateId: state.templateId === NONE ? null : state.templateId,
      defaultModel: state.defaultModel || null,
      projectIds: state.projectIds,
      createToken: state.createToken
    }
    const result = await run(() => createAgent({ input }))

    // The confirmation ran out meanwhile: the step asks again and keeps what is typed here.
    if (errors.value.password) {
      return NEEDS_PASSWORD
    }
    const account = result?.data?.createAgent

    if (!account) {
      return
    }
    emit('created', { id: account.id, name: account.name })

    const created = account.agent?.newToken

    if (created) {
      token.value = created.plainTextToken
      tokenName.value = created.token.name
      tokenSlug.value = account.agent!.slug
    } else {
      emit('close')
    }
  })
}
</script>

<template>
  <AppDialog
    :open="open"
    :label="t('agents.new.title')"
    @wa-hide="keepOpenWhileBusy"
    @update:open="onOpenChange"
  >
    <div
      v-if="token"
      class="wa-stack wa-gap-s"
    >
      <AppCallout
        variant="warning"
        :title="t('admin.users.agent.showOnceTitle', { agent: state.name })"
        :description="t('admin.users.agent.showOnce')"
      />
      <div class="create-token">
        <FormInput
          :model-value="token"
          :label="t('admin.users.agent.token')"
          readonly
          class="create-token-field"
        />
        <wa-button
          appearance="outlined"
          variant="neutral"
          @click="copy(token)"
        >
          <wa-icon
            name="copy"
            :label="t('admin.users.agent.copyToken')"
          ></wa-icon>
        </wa-button>
      </div>
      <AgentTokenStoreGuide
        :name="tokenVariableName(tokenName, state.name)"
        :slug="tokenSlug"
      />
    </div>

    <form
      v-else
      id="agent-create-form"
      class="wa-stack wa-gap-m"
      @submit.prevent="submit"
    >
      <div
        v-if="fromCard && !choosingTemplate"
        class="create-template"
      >
        <span>{{ t('agents.new.templateFrom', { name: currentTemplate?.name ?? t('agents.new.noTemplate') }) }}</span>
        <wa-button
          appearance="plain"
          variant="neutral"
          size="s"
          @click="choosingTemplate = true"
        >
          {{ t('agents.new.templateChange') }}
        </wa-button>
      </div>
      <FormSelect
        v-else
        v-model="state.templateId"
        :items="templateItems"
        :label="t('agents.new.template')"
        :hint="t('agents.new.templateHint')"
        :error="errors.templateId"
      />
      <div class="wa-stack wa-gap-2xs">
        <FormInput
          v-model="state.name"
          name="name"
          :label="t('agents.new.name')"
          :hint="t('agents.new.nameHint')"
          :error="errors.name"
          maxlength="120"
          autofocus
          required
        />
        <p
          v-if="sameName"
          class="create-warning"
          role="status"
        >
          {{ t('agents.new.sameName', { name: state.name.trim() }) }}
        </p>
      </div>
      <fieldset class="create-projects">
        <legend class="wa-form-control-label">
          {{ t('agents.projects.title') }}
        </legend>
        <AgentProjectList
          v-model="state.projectIds"
          :projects="projects"
          :label="t('agents.projects.title')"
          max-height="12rem"
        />
        <p class="create-hint">
          {{ t('agents.projects.hint') }}
          {{ t('agents.new.projectsLater') }}
        </p>
      </fieldset>
      <FormSelect
        v-model="state.defaultModel"
        :items="modelItems"
        :label="t('agents.new.model')"
        :hint="t('agents.persona.modelHint')"
        :error="errors.defaultModel"
      />
      <FormCheckbox
        v-model="state.createToken"
        :label="t('agents.new.createToken')"
        :hint="t('agents.new.createTokenHint')"
      />
    </form>
    <PasswordConfirmField
      v-if="!token"
      class="create-password"
      :step="step"
    />

    <template #footer>
      <wa-button
        v-if="token"
        variant="brand"
        @click="stored"
      >
        {{ t('admin.users.agent.tokenStored') }}
      </wa-button>
      <template v-else>
        <wa-button
          appearance="plain"
          variant="neutral"
          @click="emit('close')"
        >
          {{ t('common.cancel') }}
        </wa-button>
        <wa-button
          type="submit"
          form="agent-create-form"
          variant="brand"
          :loading="step.working"
          :disabled="step.waiting"
        >
          {{ t('agents.new.submit') }}
        </wa-button>
      </template>
    </template>
  </AppDialog>
</template>

<style scoped>
.create-template {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: var(--wa-space-s);
}

.create-warning,
.create-hint {
  margin: 0;
  font-size: var(--wa-font-size-s);
}

.create-warning {
  color: var(--wa-color-warning-on-quiet);
}

.create-hint {
  margin-block-start: var(--wa-space-xs);
  color: var(--wa-color-text-quiet);
}

.create-projects {
  min-inline-size: 0;
  margin: 0;
  padding: 0;
  border: 0;
}

.create-token {
  display: flex;
  align-items: flex-end;
  gap: var(--wa-space-s);
}

.create-token-field {
  flex: 1;
  min-inline-size: 0;
  font-family: var(--wa-font-family-code);
}

.create-password {
  margin-block-start: var(--wa-space-m);
}

@media (max-width: 40em) {
  .create-projects :deep(.agent-projects) {
    max-block-size: 40vh !important;
  }
}
</style>
