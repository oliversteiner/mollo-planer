<script setup lang="ts">
/** Vertical list of links of the sidebar; the page you are on is marked (aria-current). */
export interface NavItem {
  label: string
  /** Font Awesome name, for example "gauge-high"; may come from the database. */
  icon?: string | null
  /** Shown when there is no (valid) icon. */
  fallbackIcon?: string
  to: string
  /** Only this exact path counts as the current page (not its sub pages). */
  exact?: boolean
  /** A number as a pill after the label (UX rule 6); none or 0: no pill. */
  count?: number
  /** Name for screen readers when a count belongs to it ("Ideen, 2 Vorschläge für dich"). */
  countLabel?: string
}

defineProps<{
  items: readonly NavItem[]
  /** Name of the navigation for screen readers. */
  label?: string
}>()

const route = useRoute()

/** The link of the page you are on, or of a page above it (unless `exact`). */
function isCurrent(item: NavItem): boolean {
  return route.path === item.to || (!item.exact && route.path.startsWith(`${item.to}/`))
}
</script>

<template>
  <nav
    :aria-label="label"
    class="nav-list"
  >
    <ul>
      <li
        v-for="item in items"
        :key="item.to"
      >
        <NuxtLink
          :to="item.to"
          class="nav-link"
          :class="{ 'nav-link-active': isCurrent(item) }"
          :aria-current="isCurrent(item) ? 'page' : undefined"
          :aria-label="item.count ? item.countLabel : undefined"
        >
          <ItemIcon
            :name="item.icon"
            :fallback="item.fallbackIcon ?? item.icon ?? 'circle'"
            class="nav-icon"
          />
          <span class="nav-name">{{ item.label }}</span>
          <wa-badge
            v-if="item.count"
            pill
            variant="brand"
            class="nav-count"
            aria-hidden="true"
          >
            {{ item.count }}
          </wa-badge>
        </NuxtLink>
      </li>
    </ul>
  </nav>
</template>

<style scoped>
ul {
  display: flex;
  flex-direction: column;
  gap: var(--wa-space-3xs);
  margin: 0;
  padding: 0;
  list-style: none;
}

/* Web Awesome indents list items; here it pushed the links out of the sidebar. */
li {
  margin: 0;
}

.nav-link {
  display: flex;
  align-items: center;
  gap: var(--wa-space-s);
  min-block-size: 2.5rem;
  padding: var(--wa-space-xs) var(--wa-space-s);
  border-radius: var(--wa-border-radius-m);
  color: var(--wa-color-text-quiet);
  text-decoration: none;
}

.nav-link:hover {
  background-color: var(--wa-color-surface-lowered);
  color: var(--wa-color-text-normal);
}

/* A long name takes two lines and never scrolls sideways (Auftrag 117). */
.nav-name {
  display: -webkit-box;
  overflow: hidden;
  min-inline-size: 0;
  hyphens: auto;
  overflow-wrap: anywhere;
  -webkit-box-orient: vertical;
  -webkit-line-clamp: 2;
}

.nav-count {
  flex: none;
  margin-inline-start: auto;
}

.nav-icon {
  flex: none;
  inline-size: 1.25em;
}

/* Inside the link: the navigation scrolls and would cut the ring of its first and last entry. */
.nav-link:focus-visible {
  outline: var(--wa-focus-ring);
  outline-offset: calc(-1 * var(--wa-focus-ring-width));
}

.nav-link-active,
.nav-link-active:hover {
  background-color: var(--wa-color-surface-lowered);
  color: var(--wa-color-brand-on-quiet);
  font-weight: var(--wa-font-weight-semibold);
}
</style>
