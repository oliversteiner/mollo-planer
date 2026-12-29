<script setup lang="ts">
/**
 * The shell of an app of the kit, on <wa-page>: the navigation is a sidebar on wide screens and a drawer (with its own
 * hamburger button) on narrow ones. It draws the registered menus (composables/useMenu.ts) and knows no page of the app.
 *
 * Slots: `banner` (a notice above the header bar; its root carries slot="banner"), `topbar` (right side of the header
 * bar), `brand` (logo), `account` (who is signed in, on the button of the user menu), `meta` (the quiet line under it), the page itself, and `after` (dialogs and drawers that hang in the shell once).
 */
const props = defineProps<{
  /** Whether the person has a system right; an entry without its right is not there. */
  can: (right: string) => boolean
  /** The heading of the user menu, for example the e-mail address; without it nobody is signed in and the menu is gone. */
  account?: string | null
}>()

defineSlots<{
  banner?: () => unknown
  topbar: () => unknown
  brand: () => unknown
  account: () => unknown
  meta: () => unknown
  default: () => unknown
  after: () => unknown
}>()

const { t } = useI18n()
const route = useRoute()

const mainMenu = useMenu('main', right => props.can(right))
const userMenu = useMenu('user', right => props.can(right))
const userEntries = computed(() => userMenu.value.flatMap(section => section.entries))

function onUserMenu(event: CustomEvent<{ item: { value: string } }>): void {
  const entry = userEntries.value.find(candidate => candidate.key === event.detail.item.value)

  if (entry?.run) {
    void entry.run()
  } else if (entry?.to) {
    void navigateTo(entry.to)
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
 * when the route changes (sidebar, user menu) and when the link of the current page
 * is chosen again (no route change then). wa-page closes it; the focus goes back to the toggle (see above).
 */
const page = useTemplateRef<HTMLElement & { hideNavigation: () => void }>('page')

watch(() => route.fullPath, () => page.value?.hideNavigation())

function closeNavigationOnLink(event: MouseEvent): void {
  if ((event.target as HTMLElement).closest('a[href]')) {
    page.value?.hideNavigation()
  }
}
</script>

<template>
  <wa-page
    ref="page"
    mobile-breakpoint="1024px"
    class="app-shell"
    @wa-after-hide="returnFocusToNavigationToggle"
    @click="skipToContent"
  >
    <span slot="skip-to-content">{{ t('nav.skipToContent') }}</span>

    <slot name="banner"></slot>

    <!-- Zen has its own frame, so the header bar and the sidebar are hidden there. -->
    <div
      slot="header"
      class="app-topbar"
      data-zen="hide"
    >
      <slot name="topbar"></slot>
    </div>

    <div
      slot="navigation-header"
      class="app-header"
      data-zen="hide"
    >
      <slot name="brand"></slot>
    </div>

    <MenuNavigation
      slot="navigation"
      data-zen="hide"
      :sections="mainMenu"
      @click="closeNavigationOnLink"
    />

    <div
      slot="navigation-footer"
      class="app-footer"
      data-zen="hide"
    >
      <wa-dropdown
        v-if="account"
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
          <slot name="account"></slot>
        </wa-button>
        <h3>{{ account }}</h3>
        <wa-dropdown-item
          v-for="entry in userEntries"
          :key="entry.key"
          :value="entry.key"
        >
          <wa-icon
            slot="icon"
            :name="entry.icon ?? entry.fallbackIcon"
          ></wa-icon>
          {{ entry.text ?? t(entry.label ?? entry.key) }}
        </wa-dropdown-item>
      </wa-dropdown>
      <slot name="meta"></slot>
    </div>

    <main
      id="main-content"
      tabindex="-1"
    >
      <slot></slot>
    </main>

    <slot name="after"></slot>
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
</style>
