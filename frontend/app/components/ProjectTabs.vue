<script setup lang="ts">
/**
 * Pages of a project as tabs below the page header: links (each page has
 * its own address), the current one underlined. "Tasks" keeps the address
 * /kanban, the mails of the backend link to it.
 */
const props = defineProps<{
  projectId: string
  /** Show "Settings" (only when the viewer may change, archive or delete the project). */
  withSettings?: boolean
  /** Show "Trash" (only with trash.restore or trash.purge). */
  withTrash?: boolean
  /** Open ideas the viewer reads in this project: the number at «Ideas». */
  ideasCount?: number
}>()

const { t } = useI18n()
const route = useRoute()

const tabs = computed(() => {
  const base = `/projects/${props.projectId}`

  return [
    { label: t('project.tabs.milestones'), to: base, exact: true },
    { label: t('project.tabs.todos'), to: `${base}/todos` },
    { label: t('project.tabs.tasks'), to: `${base}/kanban` },
    { label: t('project.tabs.ideas'), to: `${base}/ideas`, count: props.ideasCount ?? 0 },
    { label: t('project.tabs.documents'), to: `${base}/documents` },
    { label: t('project.tabs.members'), to: `${base}/members` },
    { label: t('project.tabs.statistics'), to: `${base}/statistics` },
    ...(props.withSettings ? [{ label: t('project.tabs.settings'), to: `${base}/settings` }] : []),
    ...(props.withTrash ? [{ label: t('project.tabs.trash'), to: `${base}/trash` }] : [])
  ]
})

function isCurrent(tab: { to: string, exact?: boolean }): boolean {
  return route.path === tab.to || (!tab.exact && route.path.startsWith(`${tab.to}/`))
}
</script>

<template>
  <nav
    class="project-tabs"
    :aria-label="t('project.tabs.label')"
  >
    <NuxtLink
      v-for="tab in tabs"
      :key="tab.to"
      :to="tab.to"
      class="project-tab"
      :aria-current="isCurrent(tab) ? 'page' : undefined"
    >
      <TabLabel
        v-if="tab.count"
        :label="tab.label"
        :count="tab.count"
      />
      <template v-else>
        {{ tab.label }}
      </template>
    </NuxtLink>
  </nav>
</template>

<style scoped>
/*
 * The bar scrolls sideways and cuts what goes beyond it: a rim on every side, taken back by the margin, leaves room for the
 * focus ring around a tab. The base line is a background, so the underline of the current tab can lie on it.
 */
.project-tabs {
  --rim: var(--wa-space-2xs);

  display: flex;
  gap: var(--wa-space-l);
  margin: calc(-1 * var(--rim));
  padding: var(--rim);
  overflow: auto hidden;
  background: linear-gradient(var(--wa-color-surface-border), var(--wa-color-surface-border)) content-box bottom / 100% var(--wa-border-width-s) no-repeat;
  scrollbar-width: thin;
}

.project-tab {
  flex: none;
  padding-block: var(--wa-space-s);
  border-block-end: var(--wa-border-width-m) solid transparent;
  color: var(--wa-color-text-quiet);
  font-weight: var(--wa-font-weight-semibold);
  text-decoration: none;
  white-space: nowrap;
}

.project-tab:hover {
  color: var(--wa-color-text-normal);
}

.project-tab:focus-visible {
  outline: var(--wa-focus-ring);
  outline-offset: var(--wa-space-3xs);
}

.project-tab[aria-current='page'] {
  border-block-end-color: var(--wa-color-brand-fill-loud);
  color: var(--wa-color-brand-on-quiet);
}
</style>
