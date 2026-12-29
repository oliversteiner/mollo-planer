<script setup lang="ts">
import versionData from '~/data/versions.json'
import { currentVersion, type VersionFile, versionNumber } from '~/utils/versions'
import { buildLabel, builtAtLabel, environmentLabel } from '~/utils/build-info'

/**
 * The frame of the planner: the shell of the kit (layers/core, AppShell) with what belongs to this app in its slots. The
 * entries of the menus are registered in plugins/menu.ts.
 */
const { t } = useI18n()
const region = useRegion()
const { viewer, can, testEnvironment } = useViewer()
const { calm } = useViewMode()
const zen = useZen()
const zenTitle = useZenTitle()
const route = useRoute()
const palette = useCommandPalette()

// The content area last visited is where Zen starts from other pages (docs/zen-modus.md §4.4).
watch(() => route.path, () => zen.remember(), { immediate: true })

/** The change of view is announced to screen readers (docs/zen-modus.md §6). */
const announcement = ref('')

watch(calm, (value) => {
  announcement.value = value ? t('zen.announceOn') : t('zen.announceOff')
})

// A newer build on the server (Auftrag 115 B): shown above the header bar and announced once.
const { available: newVersion } = useNewVersion()

watch(newVersion, (value) => {
  if (value) announcement.value = t('newVersion.text')
})

useViewShortcuts()
const roleName = useRoleName()

/**
 * «New project» from every page (Auftrag 89): the command is here, not on one page, and the dialog hangs here once.
 * The button stays at the page «Projects» and at the dashboard; they open the same dialog.
 */
const projectCreate = useProjectCreate()

/** The dialog (with its editor) is built at the first opening, not on every page. */
const projectCreateBuilt = ref(false)

watch(projectCreate.open, (isOpen) => {
  projectCreateBuilt.value ||= isOpen
}, { immediate: true })

useCommands(() => [{
  id: 'projects-create',
  label: t('projects.create.open'),
  icon: 'folder-plus',
  right: 'PROJECTS_CREATE',
  group: 'action',
  run: projectCreate.show
}])

/** The current (highest released) version, shown under the user menu. */
const appVersion = currentVersion((versionData as VersionFile).versions)

// Which build runs (Auftrag 109): the details sit in a tooltip on the version; copying lives on the version page.
const { info: buildInfo, load: loadBuildInfo } = useBuildInfo()
const versionTooltipId = useId()
const buildDate = computed(() => builtAtLabel(buildInfo.value?.builtAt, region.value, t))
const buildEnvironment = computed(() => environmentLabel(buildInfo.value?.environment))
onMounted(() => {
  void loadBuildInfo()
})
</script>

<template>
  <AppShell
    :can="can"
    :account="viewer?.email"
  >
    <template #banner>
      <NewVersionNotice v-if="newVersion" />
    </template>

    <!-- The header bar: search (the magnifier) and Zen. -->
    <template #topbar>
      <wa-badge
        v-if="testEnvironment"
        variant="warning"
        appearance="filled"
        class="app-test-badge"
        :title="t('app.testEnvironmentHint')"
      >
        {{ t('app.testEnvironment') }}
      </wa-badge>
      <wa-button
        appearance="plain"
        variant="neutral"
        @click="palette.show()"
      >
        <wa-icon
          name="magnifying-glass"
          :label="t('command.open')"
        ></wa-icon>
      </wa-button>
      <wa-button
        appearance="outlined"
        variant="neutral"
        @click="zen.start()"
      >
        <wa-icon
          slot="start"
          name="leaf"
          :label="t('zen.start')"
        ></wa-icon>
        <span
          class="app-topbar-label"
          aria-hidden="true"
        >{{ t('zen.name') }}</span>
      </wa-button>
    </template>

    <template #brand>
      <NuxtLink
        to="/"
        class="app-name"
      >
        <AppLogo />
      </NuxtLink>
    </template>

    <template #account>
      <UserLine
        v-if="viewer"
        :name="viewer.name"
        :src="viewer.avatarUrl"
        :description="viewer.email"
        :detail="roleName(viewer.role)"
        size="sm"
      />
    </template>

    <template #meta>
      <div
        v-if="appVersion"
        class="app-meta"
      >
        <NuxtLink
          :id="versionTooltipId"
          to="/system/version"
          class="app-version"
        >
          <VersionBadge
            :version="appVersion"
            :locale="region"
            :label="t('systemVersion.label')"
          />
        </NuxtLink>
        <wa-tooltip :for="versionTooltipId">
          <span class="app-version-details">
            <span>{{ t('systemVersion.label') }} {{ versionNumber(appVersion) }}</span>
            <template v-if="buildInfo">
              <span>{{ buildLabel(buildInfo, t('build.word')) }}</span>
              <span>{{ buildDate }}</span>
              <span v-if="buildEnvironment">{{ buildEnvironment }}</span>
            </template>
          </span>
        </wa-tooltip>
        <a
          href="/mcp/"
          class="app-mcp-link"
        >MCP</a>
      </div>
      <a
        v-else
        href="/mcp/"
        class="app-mcp-link"
      >MCP</a>
    </template>

    <ZenShell :title="zenTitle" />
    <slot></slot>

    <template #after>
      <p
        class="wa-visually-hidden"
        role="status"
        aria-live="polite"
      >
        {{ announcement }}
      </p>

      <PasswordPromptModal />
      <LazyProjectCreateModal
        v-if="projectCreateBuilt"
        v-model:open="projectCreate.open.value"
      />
      <CommandPalette :can="can" />
      <ZenMoodDrawer />
    </template>
  </AppShell>
</template>

<style scoped>
/* The band of the test environment stands at the left edge of the bar, the buttons stay at the right. */
.app-test-badge {
  margin-inline-end: auto;
}

/* On the phone only the icon of Zen stays (its label names the button). */
@media (max-width: 40em) {
  .app-topbar-label {
    display: none;
  }
}

/* Logo in the colour of the brand: the colour of the SVG in light mode, a lighter shade in dark mode. */
.app-name {
  display: inline-block;
  color: #612692;
  text-decoration: none;
}

:root.wa-dark .app-name {
  color: var(--wa-color-brand-on-quiet);
}

.app-name:focus-visible {
  outline: var(--wa-focus-ring);
  outline-offset: var(--wa-focus-ring-offset);
}

/* One quiet line under the user menu: the version (link to the version page) left, MCP right. */
.app-meta {
  display: flex;
  align-items: baseline;
  justify-content: space-between;
  gap: var(--wa-space-s);
  margin-block-start: var(--wa-space-2xs);
  padding-inline: var(--wa-space-s);
}

.app-version {
  min-inline-size: 0;
  border-radius: var(--wa-border-radius-m);
  color: inherit;
  overflow: hidden;
  text-decoration: none;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.app-version:hover :deep(.version-badge) {
  color: var(--wa-color-text-normal);
  text-decoration: underline;
}

.app-version:focus-visible {
  outline: var(--wa-focus-ring);
  outline-offset: var(--wa-focus-ring-offset);
}

.app-version-details {
  display: flex;
  flex-direction: column;
  font-variant-numeric: tabular-nums;
}

.app-mcp-link {
  flex: none;
  border-radius: var(--wa-border-radius-m);
  color: var(--wa-color-text-quiet);
  font-size: var(--wa-font-size-xs);
  text-decoration: none;
}

.app-mcp-link:hover {
  color: var(--wa-color-text-normal);
  text-decoration: underline;
}

.app-mcp-link:focus-visible {
  outline: var(--wa-focus-ring);
  outline-offset: var(--wa-focus-ring-offset);
}
</style>
