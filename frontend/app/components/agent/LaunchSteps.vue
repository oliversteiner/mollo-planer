<script setup lang="ts">
import type { AgentsQuery } from '~/graphql/generated/graphql'
import { helpLink } from '~/utils/manual'
import { launchCommands, pickLabels } from '~/utils/agents'
import { helpDone } from '~/utils/help-done'

/**
 * The tab «Agent einsetzen» (docs/ux-agenten.md 10): a short introduction, «Mehr erfahren», then the five steps from
 * the installed program to the running session, each with Who / Why / Effect and a command that can be copied. The
 * address in the commands is the one of this installation (the Planer's own address: the build serves the command line
 * tool and cli/version.json there, Auftrag 79). It shows no token and makes none.
 */
type Agent = AgentsQuery['agents'][number]

const props = defineProps<{ agents: readonly Agent[] }>()
const emit = defineEmits<{ create: [] }>()

const { t, locale } = useI18n()
const toast = useToast()
const planerUrl = useRequestURL().origin

const active = computed(() => props.agents.filter(agent => agent.isActive).sort((a, b) => a.name.localeCompare(b.name)))
const choice = ref<string | null>(null)
const picked = computed(() => active.value.find(agent => agent.id === choice.value) ?? active.value[0] ?? null)
const items = computed(() => pickLabels(active.value, (kind, values) => t(kind === 'pick' ? 'agents.launch.pick' : 'agents.launch.pickDuplicate', values)).map(item => ({ label: item.label, value: item.value })))
const commands = computed(() => launchCommands(planerUrl, picked.value?.slug ?? '<name>'))
const manualLink = computed(() => helpLink('agent.start', locale.value))

interface Step {
  key: 'install' | 'login' | 'setup' | 'start' | 'alias'
  command: string[]
  needsAgent?: boolean
}

const steps = computed<Step[]>(() => [
  { key: 'install', command: [commands.value.install] },
  { key: 'login', command: [commands.value.login] },
  { key: 'setup', command: [commands.value.setup], needsAgent: true },
  { key: 'start', command: [commands.value.start, commands.value.startMenu], needsAgent: true },
  { key: 'alias', command: [commands.value.alias] }
])

const shown = computed(() => steps.value.filter(step => !step.needsAgent || picked.value))

async function copy(text: string, key: Step['key']): Promise<void> {
  try {
    await copyToClipboard(text)
    toast.add({ title: t('agents.launchCopied'), color: 'success' })
    // The commands before it only prepare this computer.
    if (key === 'start') {
      helpDone('agent.start')
    }
  } catch {
    toast.add({ title: t('help.copyFailed'), color: 'error' })
  }
}
</script>

<template>
  <div class="wa-stack wa-gap-l launch">
    <p class="launch-intro">
      {{ t('agents.launch.intro') }}
    </p>

    <wa-details :summary="t('agents.launch.more')">
      <div class="wa-stack wa-gap-s">
        <p
          v-for="key in ['more1', 'more2', 'more3'] as const"
          :key="key"
        >
          <strong>{{ t(`agents.launch.${key}.lead`) }}</strong>
          {{ t(`agents.launch.${key}.text`) }}
        </p>
      </div>
    </wa-details>

    <ol
      class="launch-steps wa-list-plain"
      :aria-label="t('agents.launch.steps')"
    >
      <li
        v-for="(step, index) in shown"
        :key="step.key"
        class="launch-step"
      >
        <span class="launch-number">{{ index + 1 }}</span>
        <div class="wa-stack wa-gap-s launch-body">
          <h3 class="wa-heading-s">
            {{ t(`agents.launch.${step.key === 'setup' ? 'setup' : step.key}`) }}
          </h3>
          <dl class="launch-facts">
            <template
              v-for="fact in ['who', 'why', 'effect'] as const"
              :key="fact"
            >
              <dt>{{ t(`agents.launch.${fact}`) }}</dt>
              <dd>{{ t(`agents.launch.${step.key}${fact === 'who' ? 'Who' : fact === 'why' ? 'Why' : 'Effect'}`) }}</dd>
            </template>
          </dl>
          <FormSelect
            v-if="step.key === 'setup' && active.length"
            :model-value="picked?.id ?? null"
            :items="items"
            :label="t('agents.launch.agent')"
            class="launch-pick"
            @update:model-value="choice = $event"
          />
          <div
            v-for="command in step.command"
            :key="command"
            class="launch-command"
          >
            <code>{{ command }}</code>
            <wa-button
              appearance="outlined"
              variant="neutral"
              :data-help="step.key === 'start' ? 'agent.start' : undefined"
              @click="copy(command, step.key)"
            >
              <wa-icon
                name="copy"
                :label="t('agents.launch.copy')"
              ></wa-icon>
            </wa-button>
          </div>
        </div>
      </li>
    </ol>

    <div
      v-if="!active.length"
      class="wa-cluster wa-gap-s"
    >
      <span>{{ t('agents.launch.noAgent') }}</span>
      <wa-button
        variant="brand"
        size="s"
        @click="emit('create')"
      >
        <wa-icon
          slot="start"
          name="plus"
        ></wa-icon>
        {{ t('agents.create') }}
      </wa-button>
    </div>

    <AppCallout
      variant="neutral"
      :description="t('agents.launch.platforms')"
    />
    <NuxtLink
      v-if="manualLink"
      :to="manualLink"
    >
      {{ t('agents.launch.manual') }}
    </NuxtLink>
  </div>
</template>

<style scoped>
.launch-intro {
  margin: 0;
  color: var(--wa-color-text-quiet);
}

.launch-steps {
  display: flex;
  flex-direction: column;
  gap: var(--wa-space-l);
  margin: 0;
  padding: 0;
}

.launch-step {
  display: flex;
  align-items: flex-start;
  gap: var(--wa-space-s);
}

.launch-number {
  display: inline-flex;
  flex: none;
  align-items: center;
  justify-content: center;
  inline-size: 1.5rem;
  block-size: 1.5rem;
  border: var(--wa-border-width-s) var(--wa-border-style) var(--wa-color-surface-border);
  border-radius: 50%;
  font-size: var(--wa-font-size-xs);
}

.launch-body {
  flex: 1;
  min-inline-size: 0;
}

.launch-facts {
  display: grid;
  grid-template-columns: max-content 1fr;
  gap: var(--wa-space-3xs) var(--wa-space-m);
  margin: 0;
}

.launch-facts dt {
  color: var(--wa-color-text-quiet);
  font-size: var(--wa-font-size-s);
}

.launch-facts dd {
  margin: 0;
}

.launch-pick {
  max-inline-size: 24rem;
}

.launch-command {
  display: flex;
  align-items: center;
  gap: var(--wa-space-s);
}

.launch-command code {
  flex: 1;
  min-inline-size: 0;
  padding: var(--wa-space-xs) var(--wa-space-s);
  overflow-x: auto;
  background-color: var(--wa-color-surface-lowered);
  border-radius: var(--wa-border-radius-m);
  font-family: var(--wa-font-family-code);
  white-space: nowrap;
}

@media (max-width: 40em) {
  .launch-facts {
    grid-template-columns: 1fr;
  }

  .launch-facts dt {
    margin-block-start: var(--wa-space-2xs);
  }
}
</style>
