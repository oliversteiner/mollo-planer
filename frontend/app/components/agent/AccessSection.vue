<script setup lang="ts">
import { useMutation } from '@vue/apollo-composable'
import type { AgentPageQuery } from '~/graphql/generated/graphql'
import { createAgentTokenMutation, revokeAgentTokenMutation } from '~/graphql/admin'
import { classifyApolloError } from '~/utils/api'
import { defaultAccessName } from '~/utils/agent-access'
import { formatDateTime } from '~/utils/dates'
import { tokenVariableName } from '~/utils/token-store'

/**
 * The section «Zugänge» on the page of an agent (docs/ux-agenten.md 7.4), taken from the former dialog «Zugang für …»:
 * the accesses (name, last use, end), a new access with the password as a field, shown once in the section until it was
 * stored, revoking with a question in the row. Questions and the password stay in the section (rule R11).
 */
type Agent = NonNullable<AgentPageQuery['agent']>

const props = defineProps<{ agent: Agent }>()

const { t, localeProperties, locale } = useI18n()
const language = computed(() => localeProperties.value.language ?? 'de-CH')
const toast = useToast()
const apiBase = useApiBase()

const options = { refetchQueries: 'active' as const, awaitRefetchQueries: true }
const { mutate: createAgentToken } = useMutation(createAgentTokenMutation, options)
const { mutate: revokeAgentToken } = useMutation(revokeAgentTokenMutation, options)

const serverAddress = computed(() => `${apiBase.replace(/\/$/, '')}/mcp`)
const guideUrl = computed(() => (locale.value === 'en' ? '/mcp/' : '/mcp/de/'))

const accessName = ref('')
const nameTouched = ref(false)
const nameError = ref('')
const created = ref<string | null>(null)
/** The name the token on screen was made with: the field already suggests the next one. */
const createdName = ref('')
const revoking = ref<{ tokenId: string, name: string } | null>(null)
const { errors, run } = useGraphqlForm()
const createStep = usePasswordStep()
const revokeStep = usePasswordStep()

/** The name of a new access: the variable the token goes into, changeable (Auftrag 55 D). */
const suggestedName = computed(() => defaultAccessName(props.agent.name, props.agent.apiTokens.map(token => token.name)))
const variableName = computed(() => tokenVariableName(
  created.value === null ? accessName.value.trim() : createdName.value,
  props.agent.name,
  props.agent.apiTokens.map(token => token.name)
))

watch(suggestedName, (name) => {
  if (!nameTouched.value) {
    accessName.value = name
  }
}, { immediate: true })

function onName(value: string): void {
  accessName.value = value
  nameTouched.value = true
  nameError.value = ''
}

/**
 * One access at a time, from the click to the answer (password field included): a second click must not make a second
 * token that nobody sees. A token on screen is not replaced either: first «Abgelegt», then the next one (Auftrag 52).
 */
async function createAccess(): Promise<void> {
  if (createStep.working || created.value !== null) {
    return
  }

  if (!accessName.value.trim()) {
    nameError.value = t('admin.users.agent.nameMissing')

    return
  }
  nameError.value = ''

  await createStep.run(async () => {
    const name = accessName.value.trim()
    const result = await run(() => createAgentToken({ userId: props.agent.id, name }))

    // The confirmation ran out meanwhile: the step asks again and keeps what is typed here.
    if (errors.value.password) {
      return NEEDS_PASSWORD
    }
    const token = result?.data?.createAgentToken

    if (token) {
      created.value = token.plainTextToken
      createdName.value = name
      nameTouched.value = false
      accessName.value = suggestedName.value
    }
  })
}

async function copy(text: string): Promise<void> {
  try {
    await copyToClipboard(text)
    toast.add({ title: t('claude.copied'), color: 'success' })
  } catch {
    toast.add({ title: t('help.copyFailed'), color: 'error' })
  }
}

function askRevoke(token: { id: string, name: string }): void {
  revokeStep.cancel()
  revoking.value = { tokenId: token.id, name: token.name }
}

function cancelRevoke(): void {
  revoking.value = null
  revokeStep.cancel()
}

/** The question of the row was answered with «Widerrufen»: asks for the password in the row first, if needed. */
async function confirmRevoke(): Promise<void> {
  const target = revoking.value

  if (!target || revokeStep.working) {
    return
  }

  await revokeStep.run(async () => {
    try {
      await revokeAgentToken({ userId: props.agent.id, tokenId: target.tokenId })
    } catch (failure) {
      // Without a recent confirmation the server asks for it: the row shows the field. Anything else is reported.
      return classifyApolloError(failure).fields.password ? NEEDS_PASSWORD : undefined
    }
    toast.add({ title: t('admin.users.agent.revoked'), color: 'success' })
    revoking.value = null
  })
}

/** An access that is shown once must not be lost by leaving the page. */
const showsToken = computed(() => created.value !== null)
defineExpose({ showsToken })
</script>

<template>
  <section
    id="zugaenge"
    class="wa-stack wa-gap-m"
  >
    <h2 class="wa-heading-m">
      {{ t('agents.access.title') }}
    </h2>
    <p class="access-intro">
      {{ t('agents.access.intro') }}
    </p>

    <div
      v-if="created"
      class="wa-stack wa-gap-s"
    >
      <AppCallout
        variant="warning"
        :title="t('admin.users.agent.showOnceTitle', { agent: agent.name })"
        :description="t('admin.users.agent.showOnce')"
      />
      <div class="access-copy">
        <FormInput
          :model-value="created"
          :label="t('admin.users.agent.token')"
          readonly
          class="access-copy-field access-token"
        />
        <wa-button
          appearance="outlined"
          variant="neutral"
          @click="copy(created)"
        >
          <wa-icon
            name="copy"
            :label="t('admin.users.agent.copyToken')"
          ></wa-icon>
        </wa-button>
      </div>
      <AgentTokenStoreGuide
        :name="variableName"
        :slug="agent.slug"
      />
      <div>
        <wa-button
          variant="brand"
          @click="created = null"
        >
          {{ t('admin.users.agent.tokenStored') }}
        </wa-button>
      </div>
    </div>

    <ul
      v-if="agent.apiTokens.length"
      class="access-list wa-list-plain"
    >
      <li
        v-for="token in agent.apiTokens"
        :key="token.id"
        class="access-row"
      >
        <wa-icon
          name="key"
          class="access-icon"
        ></wa-icon>
        <span class="access-text">
          <span class="access-name">{{ token.name }}</span>
          <span class="access-sub">
            {{ token.lastUsedAt ? t('claude.lastUsed', { date: formatDateTime(token.lastUsedAt, language) }) : t('claude.neverUsed') }}
            <template v-if="token.expiresAt"> · {{ t('claude.expires', { date: formatDateTime(token.expiresAt, language) }) }}</template>
          </span>
        </span>
        <wa-button
          v-if="revoking?.tokenId !== token.id"
          appearance="plain"
          variant="neutral"
          size="s"
          @click="askRevoke(token)"
        >
          <wa-icon
            name="trash"
            :label="t('admin.users.agent.revoke', { name: token.name })"
          ></wa-icon>
        </wa-button>
        <div
          v-else
          class="access-question wa-stack wa-gap-s"
          role="group"
          :aria-label="t('admin.users.agent.revokeTitle', { name: token.name })"
        >
          <strong>{{ t('admin.users.agent.revokeTitle', { name: token.name }) }}</strong>
          <p class="access-sub">
            {{ t('admin.users.agent.revokeDescription', { agent: agent.name }) }}
          </p>
          <PasswordConfirmField :step="revokeStep" />
          <div
            v-if="!revokeStep.waiting"
            class="wa-cluster wa-gap-s"
          >
            <wa-button
              variant="danger"
              size="s"
              :loading="revokeStep.working"
              @click="confirmRevoke"
            >
              {{ t('admin.users.agent.revokeConfirm') }}
            </wa-button>
            <wa-button
              appearance="plain"
              variant="neutral"
              size="s"
              @click="cancelRevoke"
            >
              {{ t('common.cancel') }}
            </wa-button>
          </div>
        </div>
      </li>
    </ul>
    <p
      v-else
      class="access-sub"
    >
      {{ t('admin.users.agent.none') }}
    </p>

    <form
      class="access-form"
      @submit.prevent="createAccess"
    >
      <FormInput
        :model-value="accessName"
        class="access-form-input"
        name="access-name"
        :label="t('admin.users.agent.name')"
        :hint="t('admin.users.agent.nameHint')"
        :error="nameError || errors.name || errors.userId"
        maxlength="60"
        @update:model-value="onName"
      />
      <wa-button
        data-help="agent.create-token"
        type="submit"
        variant="brand"
        :loading="createStep.working"
        :disabled="created !== null || createStep.waiting"
      >
        <wa-icon
          slot="start"
          name="key"
        ></wa-icon>
        {{ t('admin.users.agent.create') }}
      </wa-button>
    </form>
    <PasswordConfirmField :step="createStep" />
    <AgentTokenStoreGuide
      v-if="!created"
      :name="variableName"
      :slug="agent.slug"
    />

    <div class="wa-stack wa-gap-2xs">
      <span class="wa-form-control-label">{{ t('admin.users.access.address') }}</span>
      <div class="access-copy">
        <FormInput
          :model-value="serverAddress"
          :label="t('admin.users.access.address')"
          hide-label
          readonly
          class="access-copy-field"
        />
        <wa-button
          appearance="outlined"
          variant="neutral"
          @click="copy(serverAddress)"
        >
          <wa-icon
            name="copy"
            :label="t('admin.users.access.copyAddress')"
          ></wa-icon>
        </wa-button>
      </div>
      <a
        :href="guideUrl"
        target="_blank"
        rel="noopener"
        class="access-sub"
      >{{ t('admin.users.access.guide') }}</a>
    </div>
  </section>
</template>

<style scoped>
.access-intro {
  margin: 0;
  color: var(--wa-color-text-quiet);
}

.access-copy {
  display: flex;
  align-items: center;
  gap: var(--wa-space-s);
}

.access-copy-field {
  flex: 1;
  min-inline-size: 0;
}

.access-token {
  font-family: var(--wa-font-family-code);
}

.access-list {
  margin: 0;
  padding: 0;
  border: var(--wa-border-width-s) var(--wa-border-style) var(--wa-color-surface-border);
  border-radius: var(--wa-border-radius-m);
}

.access-row {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: var(--wa-space-s);
  padding: var(--wa-space-xs) var(--wa-space-s);
}

.access-row + .access-row {
  border-block-start: var(--wa-border-width-s) var(--wa-border-style) var(--wa-color-surface-border);
}

.access-icon {
  font-size: var(--wa-font-size-l);
  color: var(--wa-color-brand-on-quiet);
}

.access-text {
  display: flex;
  flex: 1;
  flex-direction: column;
  min-inline-size: 0;
}

.access-name {
  overflow: hidden;
  font-weight: var(--wa-font-weight-semibold);
  text-overflow: ellipsis;
  white-space: nowrap;
}

.access-sub {
  margin: 0;
  color: var(--wa-color-text-quiet);
  font-size: var(--wa-font-size-xs);
}

.access-question {
  flex-basis: 100%;
  padding-block-start: var(--wa-space-xs);
}

.access-form {
  display: flex;
  flex-wrap: wrap;
  align-items: flex-start;
  gap: var(--wa-space-s);
}

/* The suggested name is long (MOLLOPLANER_<AGENT>_TOKEN): the field has the whole width, the button goes below it. */
.access-form-input {
  flex: 1 1 100%;
  min-inline-size: 12rem;
}
</style>
