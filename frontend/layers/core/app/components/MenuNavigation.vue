<script setup lang="ts">
import type { MenuEntry, MenuSection } from '../utils/menu'
import type { NavItem } from './NavList.vue'

/** The sections of the sidebar, drawn from the registered menu (composables/useMenu.ts). */
defineProps<{
  sections: readonly MenuSection[]
}>()

const { t } = useI18n()

function links(entries: readonly MenuEntry[]): NavItem[] {
  return entries.flatMap(entry => entry.to === undefined
    ? []
    : [{
        label: entry.text ?? t(entry.label ?? entry.key),
        icon: entry.icon,
        fallbackIcon: entry.fallbackIcon,
        to: entry.to,
        exact: entry.exact,
        count: entry.count,
        countLabel: entry.count && entry.countLabel ? t(entry.countLabel, { count: entry.count }, entry.count) : undefined
      }])
}
</script>

<template>
  <div class="app-navigation">
    <template
      v-for="section in sections"
      :key="section.key"
    >
      <NavList
        v-if="section.look === 'plain'"
        :items="links(section.entries)"
        :label="t(section.label)"
      />
      <section
        v-else-if="section.look === 'list'"
        class="sidebar-list"
        :aria-label="t(section.label)"
      >
        <h2 class="sidebar-heading">
          {{ t(section.label) }}
        </h2>

        <NavList
          v-if="section.entries.length"
          :items="links(section.entries)"
          class="sidebar-list-entries"
        />
        <p
          v-else-if="section.empty"
          class="sidebar-empty"
        >
          {{ t(section.empty) }}
        </p>
      </section>
      <!-- Closed by default; the user opens it with the summary. -->
      <wa-details
        v-else
        class="app-section"
        appearance="plain"
      >
        <span
          slot="summary"
          class="app-heading"
        >{{ t(section.label) }}</span>
        <NavList
          :items="links(section.entries)"
          :label="t(section.label)"
        />
      </wa-details>
    </template>
  </div>
</template>

<style scoped>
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

.app-section {
  display: flex;
  flex-direction: column;
  gap: var(--wa-space-xs);
}

.sidebar-list {
  display: flex;
  flex-direction: column;
  gap: var(--wa-space-xs);
  min-block-size: 0;
}

.sidebar-heading {
  margin: 0;
  padding: 0 var(--wa-space-s);
  color: var(--wa-color-text-quiet);
  font-size: var(--wa-font-size-xs);
  font-weight: var(--wa-font-weight-semibold);
  letter-spacing: 0.05em;
  text-transform: uppercase;
}

/* Many entries scroll inside the sidebar. */
.sidebar-list-entries {
  max-block-size: 40vh;
  overflow-y: auto;
}

.sidebar-empty {
  margin: 0;
  padding-inline: var(--wa-space-s);
  color: var(--wa-color-text-quiet);
  font-size: var(--wa-font-size-s);
}
</style>
