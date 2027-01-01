<script setup lang="ts">
import { useQuery } from '@vue/apollo-composable'
import { projectsQuery } from '~/graphql/projects'
import { groupByFolder } from '~/utils/project-folders'

/**
 * The projects the viewer sees, then the archived ones in a section of their
 * own, closed at first (docs/auftrag-m2.md §1.6). With folders (Auftrag 117) the projects stand in sections, in the order
 * of the sidebar, and a filter shows one of them.
 */
const { t } = useI18n()
const { can } = useViewer()

useHead({ title: () => t('projects.title') })

const { result, loading } = useQuery(projectsQuery, null, { fetchPolicy: 'cache-and-network' })

const projects = computed(() => result.value?.projects ?? [])

const { result: archivedResult } = useQuery(projectsQuery, { archived: true }, { fetchPolicy: 'cache-and-network' })
const archived = computed(() => archivedResult.value?.projects ?? [])
const { show: showCreate } = useProjectCreate()

const { folders, loaded: foldersLoaded, loading: foldersLoading } = useFolderData()
/** Not first all cards together and then in sections; without an answer about the folders the projects show anyway. */
const waiting = computed(() => (loading.value && !result.value) || (foldersLoading.value && !foldersLoaded.value))
const { manage } = useFolderDialogs()

const ALL = 'all'
const LOOSE = 'none'
const chosen = ref<string | null>(ALL)
/** The folder of the filter may have been deleted meanwhile. */
const filter = computed({
  get: () => chosen.value === LOOSE || folders.value.some(folder => folder.id === chosen.value) ? chosen.value : ALL,
  set: value => chosen.value = value
})
const filterItems = computed(() => [
  { label: t('folders.all'), value: ALL },
  { label: t('folders.without'), value: LOOSE },
  ...folders.value.map(folder => ({ label: folder.name, value: folder.id }))
])

const sections = computed(() => {
  const { loose, groups } = groupByFolder(projects.value, folders.value)

  return [
    // All projects sorted: no empty section for the rest.
    ...(loose.length || filter.value === LOOSE ? [{ id: LOOSE, name: t('folders.without'), icon: undefined, empty: t('folders.empty'), projects: loose }] : []),
    ...groups.map(({ folder, projects }) => ({ id: folder.id, name: folder.name, icon: folder.icon ?? 'folder', empty: t('folders.emptyPage'), projects }))
  ].filter(section => filter.value === ALL || section.id === filter.value)
})
</script>

<template>
  <PageFrame
    :title="t('projects.title')"
    :breadcrumbs="[{ label: t('nav.workspace'), to: '/' }, { label: t('projects.title') }]"
  >
    <template
      v-if="can('PROJECTS_CREATE') || folders.length"
      #actions
    >
      <template v-if="folders.length">
        <FormSelect
          id="projects-filter"
          v-model="filter"
          :items="filterItems"
          :label="t('folders.filter')"
          hide-label
          class="projects-filter"
        />
        <wa-button
          appearance="outlined"
          variant="neutral"
          @click="manage = {}"
        >
          {{ t('folders.manageTitle') }}
        </wa-button>
      </template>
      <wa-button
        v-if="can('PROJECTS_CREATE')"
        variant="brand"
        @click="showCreate"
      >
        <wa-icon
          slot="start"
          name="folder-plus"
        ></wa-icon>
        {{ t('projects.create.open') }}
      </wa-button>
    </template>

    <LoadingState
      v-if="waiting"
    />
    <EmptyState
      v-else-if="!projects.length"
      icon="folder-open"
      :title="t('projects.none')"
      :description="can('PROJECTS_CREATE') ? t('projects.noneAdmin') : t('projects.noneMember')"
    />
    <ProjectGrid
      v-else-if="!folders.length"
      :projects="projects"
    />
    <div
      v-else
      class="wa-stack wa-gap-xl"
    >
      <section
        v-for="section in sections"
        :key="section.id"
        class="wa-stack wa-gap-m"
        :aria-labelledby="`projects-folder-${section.id}`"
      >
        <h2
          :id="`projects-folder-${section.id}`"
          class="projects-folder"
        >
          <ItemIcon
            v-if="section.icon"
            :name="section.icon"
            fallback="folder"
          />
          <TabLabel
            :label="section.name"
            :count="section.projects.length"
          />
        </h2>
        <ProjectGrid
          v-if="section.projects.length"
          :projects="section.projects"
        />
        <p
          v-else
          class="projects-folder-empty"
        >
          {{ section.empty }}
        </p>
      </section>
    </div>

    <wa-details
      v-if="archived.length"
      class="projects-archive"
    >
      <span slot="summary">
        <wa-icon name="box-archive"></wa-icon>
        <TabLabel
          :label="t('projects.archive.title')"
          :count="archived.length"
        />
      </span>
      <ProjectGrid
        :projects="archived"
        fixed
      />
    </wa-details>
  </PageFrame>
</template>

<style scoped>
.projects-filter {
  inline-size: 14rem;
  max-inline-size: 100%;
}

.projects-folder {
  display: flex;
  gap: var(--wa-space-xs);
  align-items: center;
  margin: 0;
  font-size: var(--wa-font-size-l);
  overflow-wrap: anywhere;
}

.projects-folder-empty {
  margin: 0;
  color: var(--wa-color-text-quiet);
}

.projects-archive {
  margin-block-start: var(--wa-space-xl);
}

.projects-archive [slot='summary'] {
  display: inline-flex;
  gap: var(--wa-space-xs);
  align-items: center;
  font-weight: var(--wa-font-weight-semibold);
}
</style>
