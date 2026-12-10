<script setup lang="ts">
import { useQuery } from '@vue/apollo-composable'
import type { NavItem } from '~/components/NavList.vue'
import { proposalsForMeQuery } from '~/graphql/ideas'
import { trashQuery } from '~/graphql/trash'
import versionData from '~/data/versions.json'
import { routeRight } from '~/utils/route-rights'
import { currentVersion, type VersionFile } from '~/utils/versions'
import { buildLabel } from '~/utils/build-info'

/**
 * App shell on <wa-page>: the navigation is a sidebar on wide screens and a
 * drawer (with its own hamburger button) on narrow ones.
 */
const { t, localeProperties } = useI18n()
const { viewer, can, logout, testEnvironment } = useViewer()
const { calm } = useViewMode()
const zen = useZen()
const route = useRoute()
const palette = useCommandPalette()

// The content area last visited is where Zen starts from other pages (docs/zen-modus.md §4.4).
watch(() => route.path, () => zen.remember(), { immediate: true })

/** The change of view is announced to screen readers (docs/zen-modus.md §6). */
const announcement = ref('')

watch(calm, (value) => {
  announcement.value = value ? t('zen.announceOn') : t('zen.announceOff')
})

useViewShortcuts()
const roleName = useRoleName()

/**
 * «Projekt anlegen» from every page (Auftrag 89): the command is here, not on one page, and the dialog hangs here once.
 * The button stays at the page «Projekte» and at the dashboard; they open the same dialog.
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

// Which build runs (Auftrag 96 D): «Build 412 · a1b2c3d» under the version, copied as «1.1 · Build 412 · a1b2c3d».
const { info: buildInfo, load: loadBuildInfo, copyIdentifier } = useBuildInfo()
const buildTooltipId = useId()
const buildDate = computed(() => {
  const builtAt = buildInfo.value?.builtAt
  if (!builtAt) return t('build.unknownDate')
  const date = new Date(builtAt)

  return Number.isNaN(date.getTime())
    ? t('build.unknownDate')
    : t('build.builtAt', { date: date.toLocaleString(localeProperties.value.language ?? 'de-CH', { dateStyle: 'medium', timeStyle: 'short' }) })
})
onMounted(() => {
  void loadBuildInfo()
})

/** A menu entry is shown when its route needs no right or the viewer has it (utils/route-rights.ts). */
function allowed(item: NavItem): boolean {
  const right = routeRight(item.to)

  return right === null || can(right)
}

/** Deleted projects the viewer may bring back: „Papierkorb“ shows when there are some, or always with projects.manageAny. */
const { result: deletedProjects } = useQuery(trashQuery, { projectId: null }, { fetchPolicy: 'cache-and-network' })
const withTrash = computed(() => can('PROJECTS_MANAGE_ANY') || (deletedProjects.value?.trash.length ?? 0) > 0)

/** Open proposals of agents for the viewer: the pill at «Ideen» (the Ideas page refetches it after adopting or discarding). */
const { result: proposals } = useQuery(proposalsForMeQuery, null, { fetchPolicy: 'cache-and-network' })
const openProposals = computed(() => proposals.value?.me?.openProposalsForMe ?? 0)

const mainItems = computed<NavItem[]>(() => [
  { label: t('nav.dashboard'), icon: 'gauge-high', to: '/', exact: true },
  { label: t('nav.projects'), icon: 'folder-open', to: '/projects', exact: true },
  { label: t('nav.myTasks'), icon: 'square-check', to: '/my-tasks' },
  { label: t('nav.assistant'), icon: 'wand-magic-sparkles', to: '/assistant' },
  { label: t('nav.ideas'), icon: 'lightbulb', to: '/ideas', count: openProposals.value, countLabel: t('ideas.menuLabel', { count: openProposals.value }, openProposals.value) },
  ...(withTrash.value ? [{ label: t('nav.trash'), icon: 'trash-can', to: '/trash' }] : [])
].filter(allowed))

/**
 * The section "Billing" (Auftrag 39), only with billing.manage. Offers and orders come later as further entries,
 * under /billing as well.
 */
const billingItems = computed<NavItem[]>(() => [
  { label: t('nav.invoices'), icon: 'file-invoice-dollar', to: '/billing/invoices' },
  { label: t('nav.billable'), icon: 'list-check', to: '/billing/billable' },
  { label: t('nav.customers'), icon: 'address-book', to: '/billing/customers' },
  { label: t('nav.billingSettings'), icon: 'sliders', to: '/billing/settings' }
].filter(allowed))

/** The section "System": the database documentation (admins), the status and the version (everyone), then administration. */
const adminItems = computed<NavItem[]>(() => [
  { label: t('nav.database'), icon: 'database', to: '/system/db' },
  { label: t('nav.status'), icon: 'heart-pulse', to: '/system/status' },
  { label: t('nav.version'), icon: 'code-branch', to: '/system/version' },
  { label: t('nav.users'), icon: 'users', to: '/admin/users' },
  { label: t('nav.agents'), icon: 'robot', to: '/admin/agents' },
  { label: t('nav.roles'), icon: 'user-shield', to: '/admin/roles' },
  { label: t('nav.templates'), icon: 'copy', to: '/templates' },
  { label: t('nav.appSettings'), icon: 'sliders', to: '/admin/settings' },
  { label: t('nav.oauthClients'), icon: 'key', to: '/admin/oauth-clients' }
].filter(allowed))

function onUserMenu(event: CustomEvent<{ item: { value: string } }>): void {
  if (event.detail.item.value === 'profile') {
    void navigateTo('/profile')
  } else if (event.detail.item.value === 'help') {
    void navigateTo('/help')
  } else if (event.detail.item.value === 'logout') {
    void logout()
  }
}

/**
 * The mobile navigation drawer of wa-page does not give the focus back to its
 * toggle button when it closes (Escape, click outside, or a link). The drawer
 * reports its hiding to wa-page; the event comes from inside the page's shadow
 * DOM, so its target is the page itself. Then the focus goes back to the toggle.
 */
function returnFocusToNavigationToggle(event: Event): void {
  const page = event.currentTarget as HTMLElement

  if (event.target !== page) {
    return
  }

  page.shadowRoot?.querySelector<HTMLElement>('[part~="navigation-toggle"]')?.focus()
}

/**
 * On narrow screens the navigation is a drawer that stays open after a link was chosen (Auftrag 95). It closes
 * when the route changes (main menu, projects, administration, user menu) and when the link of the current page
 * is chosen again (no route change then). wa-page closes it; the focus goes back to the toggle (see above).
 */
const page = useTemplateRef<HTMLElement & { hideNavigation: () => void }>('page')

watch(() => route.fullPath, () => page.value?.hideNavigation())

function closeNavigationOnLink(event: MouseEvent): void {
  if ((event.target as HTMLElement).closest('a[href]')) {
    page.value?.hideNavigation()
  }
}

/** Keyboard users jump past the sidebar to the content of the page. */
function skipToContent(): void {
  document.getElementById('main-content')?.focus()
}
</script>

<template>
  <wa-page
    ref="page"
    mobile-breakpoint="1024px"
    class="app-shell"
    @wa-after-hide="returnFocusToNavigationToggle"
  >
    <a
      slot="skip-to-content"
      href="#main-content"
      class="skip-link"
      @click.prevent="skipToContent"
    >{{ t('nav.skipToContent') }}</a>

    <!-- The header bar: search (the magnifier) and Zen. Zen has its own frame, so it is hidden there. -->
    <div
      slot="header"
      class="app-topbar"
      data-zen="hide"
    >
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
        :aria-label="t('command.open')"
        @click="palette.show()"
      >
        <wa-icon name="magnifying-glass"></wa-icon>
      </wa-button>
      <wa-button
        appearance="outlined"
        variant="neutral"
        :aria-label="t('zen.start')"
        @click="zen.start()"
      >
        <wa-icon
          slot="start"
          name="leaf"
        ></wa-icon>
        <span class="app-topbar-label">{{ t('zen.name') }}</span>
      </wa-button>
    </div>

    <div
      slot="navigation-header"
      class="app-header"
      data-zen="hide"
    >
      <NuxtLink
        to="/"
        class="app-name"
      >
        <AppLogo />
      </NuxtLink>
    </div>

    <div
      slot="navigation"
      class="app-navigation"
      data-zen="hide"
      @click="closeNavigationOnLink"
    >
      <NavList
        :items="mainItems"
        :label="t('nav.main')"
      />
      <SidebarProjectList />
      <wa-details
        v-if="billingItems.length"
        class="app-admin"
        appearance="plain"
      >
        <span
          slot="summary"
          class="app-heading"
        >{{ t('nav.billing') }}</span>
        <NavList
          :items="billingItems"
          :label="t('nav.billing')"
        />
      </wa-details>
      <!-- Closed by default; the user opens it with the summary. -->
      <wa-details
        v-if="adminItems.length"
        class="app-admin"
        appearance="plain"
      >
        <span
          slot="summary"
          class="app-heading"
        >{{ t('nav.admin') }}</span>
        <NavList
          :items="adminItems"
          :label="t('nav.admin')"
        />
      </wa-details>
    </div>

    <div
      slot="navigation-footer"
      class="app-footer"
      data-zen="hide"
    >
      <wa-dropdown
        v-if="viewer"
        placement="top-start"
        @wa-select="onUserMenu"
      >
        <wa-button
          slot="trigger"
          appearance="plain"
          variant="neutral"
          with-caret
          class="user-menu-button"
          :aria-label="t('auth.userMenu')"
        >
          <UserLine
            :name="viewer.name"
            :src="viewer.avatarUrl"
            :description="viewer.email"
            :detail="roleName(viewer.role)"
            size="sm"
          />
        </wa-button>
        <h3>{{ viewer.email }}</h3>
        <wa-dropdown-item value="profile">
          <wa-icon
            slot="icon"
            name="user-gear"
          ></wa-icon>
          {{ t('profile.title') }}
        </wa-dropdown-item>
        <wa-dropdown-item value="help">
          <wa-icon
            slot="icon"
            name="circle-question"
          ></wa-icon>
          {{ t('help.title') }}
        </wa-dropdown-item>
        <wa-dropdown-item value="logout">
          <wa-icon
            slot="icon"
            name="right-from-bracket"
          ></wa-icon>
          {{ t('auth.logout') }}
        </wa-dropdown-item>
      </wa-dropdown>
      <NuxtLink
        v-if="appVersion"
        to="/system/version"
        class="app-version"
      >
        <VersionBadge
          :version="appVersion"
          :locale="localeProperties.language ?? 'de-CH'"
          :label="t('systemVersion.label')"
        />
      </NuxtLink>
      <div
        v-if="buildInfo"
        class="app-build"
      >
        <span
          :id="buildTooltipId"
          class="app-build__label"
          tabindex="0"
        >{{ buildLabel(buildInfo, t('build.word')) }}</span>
        <wa-tooltip :for="buildTooltipId">
          {{ buildDate }}
        </wa-tooltip>
        <wa-button
          size="small"
          appearance="plain"
          variant="neutral"
          data-help="system.copyBuild"
          :aria-label="t('build.copy')"
          @click="copyIdentifier"
        >
          <wa-icon name="copy"></wa-icon>
        </wa-button>
      </div>
      <a
        href="/mcp/"
        class="app-mcp-link"
      >MCP</a>
    </div>

    <main
      id="main-content"
      tabindex="-1"
    >
      <ZenShell />
      <slot />
    </main>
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
    <CommandPalette />
    <ZenMoodDrawer />
  </wa-page>
</template>

<style scoped>
.app-topbar {
  display: flex;
  align-items: center;
  justify-content: flex-end;
  gap: var(--wa-space-xs);
  padding: var(--wa-space-2xs) var(--wa-space-m);
}

/* The band of the test environment stands at the left edge of the bar, the buttons stay at the right. */
.app-test-badge {
  margin-inline-end: auto;
}

/* On the phone only the icon of Zen stays (the aria-label names it). */
@media (max-width: 40em) {
  .app-topbar-label {
    display: none;
  }
}

/*
 * The sidebar stands out: it keeps the surface of cards and panels, the
 * content area behind the pages is one step lower.
 */
.app-shell {
  --menu-width: 16rem;

  background-color: var(--wa-color-surface-lowered);
}

/* On small screens the navigation is a drawer: no column may stay reserved for it. */
.app-shell[view='mobile'] {
  --menu-width: auto;
}

.app-shell::part(menu) {
  background-color: var(--wa-color-surface-default);
  border-inline-end: var(--wa-border-width-s) var(--wa-border-style) var(--wa-color-surface-border);
}

/* The logo sits in the middle of the header of the sidebar. */
.app-header {
  display: flex;
  justify-content: center;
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

.app-navigation {
  display: flex;
  flex-direction: column;
  gap: var(--wa-space-xl);
}

/*
 * A short window: the navigation scrolls on its own, between the header and the user menu. No section shrinks to
 * nothing (the projects did) and none slides under the user menu (Auftrag 39, with the section «Abrechnung»).
 */
.app-navigation {
  min-block-size: 0;
  overflow-y: auto;
}

.app-navigation > * {
  flex-shrink: 0;
}

.app-heading {
  margin: 0;
  padding: 0 var(--wa-space-s);
  color: var(--wa-color-text-quiet);
  font-size: var(--wa-font-size-xs);
  font-weight: var(--wa-font-weight-semibold);
  letter-spacing: 0.05em;
  text-transform: uppercase;
}

.app-admin {
  display: flex;
  flex-direction: column;
  gap: var(--wa-space-xs);
}

/* In the drawer (small screens) the footer is placed at the right; it takes the whole width. */
.app-footer {
  flex: 1;
  inline-size: 100%;
}

.user-menu-button {
  inline-size: 100%;
  text-align: start;
}

/* Avatar, name and second line from the left; the caret stays at the right. */
.user-menu-button::part(base) {
  justify-content: flex-start;
}

.user-menu-button::part(label) {
  display: flex;
  flex: 1;
  min-inline-size: 0;
  text-align: start;
}

/* Under the user menu, aligned with its text. A link to the version page. */
.app-version {
  display: block;
  margin-block-start: var(--wa-space-2xs);
  padding-inline: var(--wa-space-s);
  border-radius: var(--wa-border-radius-m);
  color: inherit;
  text-decoration: none;
}

.app-version:hover :deep(.version-badge) {
  color: var(--wa-color-text-normal);
  text-decoration: underline;
}

.app-version:focus-visible {
  outline: var(--wa-focus-ring);
  outline-offset: var(--wa-focus-ring-offset);
}

/* Same place and voice as the version above it: quiet, small. */
.app-build {
  display: flex;
  align-items: center;
  gap: var(--wa-space-2xs);
  padding-inline: var(--wa-space-s);
  color: var(--wa-color-text-quiet);
  font-size: var(--wa-font-size-s);
  white-space: nowrap;
}

.app-build__label {
  border-radius: var(--wa-border-radius-s);
  font-variant-numeric: tabular-nums;
}

.app-build__label:focus-visible {
  outline: var(--wa-focus-ring);
  outline-offset: var(--wa-focus-ring-offset);
}

.app-mcp-link {
  display: block;
  margin-block-start: var(--wa-space-2xs);
  padding-inline: var(--wa-space-s);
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

wa-dropdown:has(> .user-menu-button) {
  display: block;
  inline-size: 100%;
}

/*
 * wa-page gives a slotted <main> a large padding (--wa-space-3xl). The pages
 * bring their own spacing (PageFrame), and a page that fills the screen must
 * not get taller than it, so the padding goes.
 */
main {
  padding: 0;
}

main:focus {
  outline: none;
}

.skip-link:not(:focus) {
  position: absolute;
  inline-size: 1px;
  block-size: 1px;
  overflow: hidden;
  clip-path: inset(50%);
  white-space: nowrap;
}

.skip-link:focus {
  position: fixed;
  inset-block-start: var(--wa-space-xs);
  inset-inline-start: var(--wa-space-xs);
  z-index: 1000;
  padding: var(--wa-space-xs) var(--wa-space-m);
  border-radius: var(--wa-border-radius-m);
  background-color: var(--wa-color-brand-fill-loud);
  color: var(--wa-color-brand-on-loud);
}
</style>
