<script setup lang="ts">
import { helpDone } from '~/utils/help-done'
import { HELP_STORE_TOKEN, TOKEN_STORE_SYSTEMS, tokenCheckCommand, tokenStoreSteps, tokenStoreSystem } from '~/utils/token-store'

/**
 * «Store this token in your keychain» (Auftrag 145): closed at first, below the token or the form of a new access. It
 * names the easier way (the launch command) and gives the commands per system for the way by hand. It gets the name of
 * the variable only, never the token.
 */
const props = defineProps<{
  /** Name of the environment variable, checked by the parent with `tokenVariableName`. */
  name: string
  /** Identifier of the agent for `mollo-planer agent setup`. */
  slug: string
}>()

const { t, locale } = useI18n()
const toast = useToast()

const guideUrl = computed(() => (locale.value === 'en' ? '/mcp/' : '/mcp/de/'))
const preselected = tokenStoreSystem(navigator.userAgent)
/** wa-tab-group opens its first tab when none is named; the name of no tab leaves all of them closed. */
const NO_TAB = 'none'
const systems = computed(() => TOKEN_STORE_SYSTEMS.map(system => ({ system, steps: tokenStoreSteps(system, props.name) })))

async function copy(text: string): Promise<void> {
  try {
    await copyToClipboard(text)
    toast.add({ title: t('agents.launchCopied'), color: 'success' })
    helpDone(HELP_STORE_TOKEN)
  } catch {
    toast.add({ title: t('help.copyFailed'), color: 'error' })
  }
}
</script>

<template>
  <wa-details
    :summary="t('agents.tokenStore.title')"
    :data-help="HELP_STORE_TOKEN"
    class="token-store"
  >
    <div class="wa-stack wa-gap-s">
      <p>{{ t('agents.tokenStore.easier') }}</p>
      <div class="token-store-command">
        <code>mollo-planer agent setup {{ slug }}</code>
        <wa-button
          appearance="outlined"
          variant="neutral"
          @click="copy(`mollo-planer agent setup ${slug}`)"
        >
          <wa-icon
            name="copy"
            :label="t('agents.launch.copy')"
          ></wa-icon>
        </wa-button>
      </div>
      <NuxtLink
        to="/admin/agents?tab=launch"
        target="_blank"
      >
        {{ t('agents.tokenStore.launchTab') }}
      </NuxtLink>
      <p>{{ t('agents.tokenStore.byHand', { name }) }}</p>
      <p v-if="!preselected">
        {{ t('agents.tokenStore.windows') }}
      </p>

      <wa-tab-group
        :active="preselected ?? NO_TAB"
        :aria-label="t('agents.tokenStore.systemsLabel')"
        @wa-tab-show.stop
      >
        <wa-tab
          v-for="entry in systems"
          :key="entry.system"
          slot="nav"
          :panel="entry.system"
        >
          {{ t(`agents.tokenStore.systems.${entry.system}`) }}
        </wa-tab>
        <wa-tab-panel
          v-for="entry in systems"
          :key="entry.system"
          :name="entry.system"
        >
          <ol class="token-store-steps">
            <li
              v-for="step in entry.steps"
              :key="step.key"
            >
              <p>{{ t(`agents.tokenStore.steps.${step.key}`) }}</p>
              <div
                v-for="command in step.commands"
                :key="command"
                class="token-store-command"
              >
                <code>{{ command }}</code>
                <wa-button
                  appearance="outlined"
                  variant="neutral"
                  @click="copy(command)"
                >
                  <wa-icon
                    name="copy"
                    :label="t('agents.launch.copy')"
                  ></wa-icon>
                </wa-button>
              </div>
            </li>
          </ol>
          <div class="wa-stack wa-gap-xs">
            <p>{{ t('agents.tokenStore.check') }}</p>
            <div class="token-store-command">
              <code>{{ tokenCheckCommand(name) }}</code>
              <wa-button
                appearance="outlined"
                variant="neutral"
                @click="copy(tokenCheckCommand(name))"
              >
                <wa-icon
                  name="copy"
                  :label="t('agents.launch.copy')"
                ></wa-icon>
              </wa-button>
            </div>
            <p>{{ t(entry.system === 'linux-terminal' ? 'agents.tokenStore.keepPass' : 'agents.tokenStore.keep') }}</p>
          </div>
        </wa-tab-panel>
      </wa-tab-group>

      <p>{{ t('agents.tokenStore.neverType', { name }) }}</p>
      <p>
        {{ t('agents.tokenStore.desktopApp') }}
        <a
          :href="guideUrl"
          target="_blank"
          rel="noopener"
        >{{ t('admin.users.access.guide') }}</a>
      </p>
      <p v-if="preselected">
        {{ t('agents.tokenStore.windows') }}
      </p>
    </div>
  </wa-details>
</template>

<style scoped>
.token-store p {
  margin: 0;
  overflow-wrap: anywhere;
}

.token-store-steps {
  display: flex;
  flex-direction: column;
  gap: var(--wa-space-m);
  margin-block: 0 var(--wa-space-m);
  padding-inline-start: var(--wa-space-l);
}

.token-store-steps li {
  min-inline-size: 0;
}

.token-store-command {
  display: flex;
  align-items: center;
  gap: var(--wa-space-s);
  margin-block-start: var(--wa-space-2xs);
}

.token-store-command code {
  flex: 1;
  min-inline-size: 0;
  padding: var(--wa-space-xs) var(--wa-space-s);
  background-color: var(--wa-color-surface-lowered);
  border-radius: var(--wa-border-radius-m);
  font-family: var(--wa-font-family-code);
  white-space: pre-wrap;
  overflow-wrap: anywhere;
}
</style>
