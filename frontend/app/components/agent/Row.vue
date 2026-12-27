<script setup lang="ts">
import type { ActionMenuItem } from '~/components/ActionMenu.vue'
import type { AgentsQuery } from '~/graphql/generated/graphql'
import { ACCESS_VARIANT, accessStateOf, launchCommand, relativeTime } from '~/utils/agents'

/**
 * One agent in the list (docs/ux-agenten.md 6.2): avatar, name as link, role and model, the pill «ID» (the identifier
 * only in its tooltip; choosing it copies), the projects, the state of the access as a key button, the menu. Under
 * 40em project names and the last use disappear, the access button keeps only its icon (17).
 */
type Agent = AgentsQuery['agents'][number]

const props = defineProps<{
  agent: Agent
  /** Highlight a moment: the agent was just made (6.3). */
  isNew?: boolean
}>()

const emit = defineEmits<{
  deactivate: [agent: Agent]
  reactivate: [agent: Agent]
}>()

const { t, localeProperties } = useI18n()
const toast = useToast()
const language = computed(() => localeProperties.value.language ?? 'de-CH')

const state = computed(() => accessStateOf(props.agent.accessState))
const accessLabel = computed(() => t(`agents.access.state.${state.value}`))
const quiet = computed(() => !props.agent.isActive)
const details = computed(() => [props.agent.roleLabel, modelName(props.agent.defaultModel)].filter(Boolean).join(' · '))
const projectNames = computed(() => props.agent.projects.map(project => project.name).join(' · '))
const idLabel = computed(() => t('agents.id.tooltip', { identifier: props.agent.identifier }))
const idRef = useId()

async function copy(text: string, message: string): Promise<void> {
  try {
    await copyToClipboard(text)
    toast.add({ title: message, color: 'success' })
  } catch {
    toast.add({ title: t('help.copyFailed'), color: 'error' })
  }
}

const items = computed<ActionMenuItem[][]>(() => {
  const main: ActionMenuItem[] = [{ label: t('common.edit'), icon: 'pen', onSelect: () => void navigateTo(`/admin/agents/${props.agent.id}`) }]

  if (props.agent.isActive) {
    main.push({ label: t('agents.copyLaunch'), icon: 'terminal', onSelect: () => void copy(launchCommand(props.agent.slug), t('agents.launchCopied')) })

    return [main, [{ label: t('agents.deactivate.confirm'), icon: 'user-slash', color: 'error', onSelect: () => emit('deactivate', props.agent) }]]
  }

  return [main, [{ label: t('agents.reactivate'), icon: 'rotate-left', onSelect: () => emit('reactivate', props.agent) }]]
})
</script>

<template>
  <li
    class="agent-row"
    :data-new="isNew ? '' : undefined"
    :data-quiet="quiet ? '' : undefined"
    :data-agent="agent.id"
  >
    <UserAvatar
      :name="agent.name"
      :src="agent.user.avatarUrl"
      :is-agent="true"
      size="md"
      class="agent-avatar"
    />
    <div class="agent-main">
      <div class="agent-line">
        <NuxtLink
          :to="`/admin/agents/${agent.id}`"
          class="agent-name"
          :data-agent-link="agent.id"
        >
          {{ agent.name }}
        </NuxtLink>
        <span
          v-if="details"
          class="agent-details"
          data-zen="hide"
        >{{ details }}</span>
        <wa-badge
          v-if="!agent.hasProfile && agent.isActive"
          variant="warning"
          appearance="outlined"
        >
          {{ t('agents.noProfile') }}
        </wa-badge>
        <wa-badge
          v-if="!agent.isActive"
          variant="neutral"
        >
          {{ t('agents.deactivated') }}
        </wa-badge>
      </div>
      <div class="agent-line">
        <wa-badge
          :id="idRef"
          pill
          appearance="outlined"
          variant="neutral"
          role="button"
          tabindex="0"
          class="agent-id"
          :aria-label="idLabel"
          @click="copy(agent.identifier, t('agents.id.copied'))"
          @keydown.enter.prevent="copy(agent.identifier, t('agents.id.copied'))"
          @keydown.space.prevent="copy(agent.identifier, t('agents.id.copied'))"
        >
          {{ t('agents.id.label') }}
        </wa-badge>
        <wa-tooltip :for="idRef">
          {{ idLabel }}
        </wa-tooltip>
        <span
          class="agent-projects"
          data-zen="hide"
        >{{ projectNames || t('agents.noProjects') }}</span>
      </div>
    </div>
    <div class="agent-side">
      <wa-button
        v-if="agent.isActive"
        :variant="ACCESS_VARIANT[state]"
        appearance="outlined"
        size="s"
        class="agent-access"
        :data-state="state"
        :data-agent-access="agent.id"
        @click="navigateTo(`/admin/agents/${agent.id}#zugaenge`)"
      >
        <wa-icon
          slot="start"
          name="key"
          :label="accessLabel"
        ></wa-icon>
        <span
          class="agent-access-text"
          aria-hidden="true"
        >{{ accessLabel }}</span>
      </wa-button>
      <span
        v-if="agent.isActive"
        class="agent-active"
        data-zen="hide"
      >{{ agent.lastActiveAt ? t('agents.lastActive', { time: relativeTime(agent.lastActiveAt, language) }) : t('agents.neverActive') }}</span>
    </div>
    <ActionMenu
      :items="items"
      :label="t('admin.users.actions', { name: agent.name })"
      size="m"
    />
  </li>
</template>

<style scoped>
.agent-row {
  display: flex;
  align-items: center;
  gap: var(--wa-space-s);
  padding: var(--wa-space-s) var(--wa-space-m);
}

.agent-row[data-new] {
  background-color: var(--wa-color-brand-fill-quiet);
}

.agent-row + .agent-row {
  border-block-start: var(--wa-border-width-s) var(--wa-border-style) var(--wa-color-surface-border);
}

.agent-row[data-quiet] .agent-avatar {
  filter: grayscale(1);
}

.agent-row[data-quiet] .agent-name,
.agent-row[data-quiet] .agent-details,
.agent-row[data-quiet] .agent-projects {
  color: var(--wa-color-text-quiet);
}

.agent-main {
  display: flex;
  flex: 1;
  flex-direction: column;
  gap: var(--wa-space-3xs);
  min-inline-size: 0;
}

.agent-line {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: var(--wa-space-xs);
}

.agent-name {
  font-weight: var(--wa-font-weight-semibold);
  color: var(--wa-color-text-normal);
  text-decoration: none;
}

.agent-name:hover {
  text-decoration: underline;
}

.agent-details,
.agent-projects,
.agent-active {
  color: var(--wa-color-text-quiet);
  font-size: var(--wa-font-size-s);
}

.agent-id {
  cursor: pointer;
}

.agent-side {
  display: flex;
  flex: none;
  flex-direction: column;
  align-items: flex-end;
  gap: var(--wa-space-3xs);
}

.agent-access {
  white-space: nowrap;
}

@media (max-width: 40em) {
  .agent-row {
    flex-wrap: wrap;
  }

  .agent-details,
  .agent-projects,
  .agent-active {
    display: none;
  }

  .agent-access-text {
    display: none;
  }

  .agent-access {
    min-inline-size: 2.75rem;
    min-block-size: 2.75rem;
  }
}
</style>
