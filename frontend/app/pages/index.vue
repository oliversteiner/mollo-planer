<script setup lang="ts">
import { useQuery } from '@vue/apollo-composable'
import { agentCountQuery } from '~/graphql/agents'
import { dashboardQuery } from '~/graphql/dashboard'
import { proposalsForMeQuery } from '~/graphql/ideas'
import { filterByProject } from '~/utils/project-filter'

const { t } = useI18n()
const { viewer, can } = useViewer()
const { show: showCreate } = useProjectCreate()

useHead({ title: () => t('dashboard.title') })

// Fetches more upcoming todos than shown, so the project filter still finds its todos; 8 are shown.
const UPCOMING_SHOWN = 8
const { result, loading } = useQuery(dashboardQuery, { limit: 50 }, { fetchPolicy: 'cache-and-network' })

const dashboard = computed(() => result.value?.dashboard)

/**
 * The hint «Mit Agenten arbeiten» (docs/ux-agenten.md 6.6): only with agents.manage, only while there is no agent, and
 * only until this browser dismissed it (localStorage). It is not shown in the calm view.
 */
const { result: agentsResult } = useQuery(agentCountQuery, null, () => ({ enabled: can('AGENTS_MANAGE'), fetchPolicy: 'cache-and-network' }))
const hintDismissed = useStoredSwitch('mollo.hint.agents')
const showAgentHint = computed(() => can('AGENTS_MANAGE') && agentsResult.value !== undefined && agentsResult.value.agents.length === 0 && !hintDismissed.value)

/** Proposals of agents waiting for the viewer: work, not a hint, so it cannot be dismissed (docs/ux-agenten.md 14.1). */
const { result: proposalsResult } = useQuery(proposalsForMeQuery, null, { fetchPolicy: 'cache-and-network' })
const openProposals = computed(() => proposalsResult.value?.me?.openProposalsForMe ?? 0)

/** Only the items of this project; null shows all. */
const project = ref<string | null>(null)
const myOpenTasks = computed(() => filterByProject(dashboard.value?.myOpenTasks ?? [], project.value, task => task.todo.milestone.project.id))
const upcomingTodos = computed(() => filterByProject(dashboard.value?.upcomingTodos ?? [], project.value, todo => todo.milestone.project.id).slice(0, UPCOMING_SHOWN))
const projects = computed(() => filterByProject(dashboard.value?.projects ?? [], project.value, item => item.id))

/** "Guten Morgen, Anna": by the time of day, with the first name. */
const greeting = computed(() => {
  const hour = new Date().getHours()
  const key = hour < 11 ? 'greetingMorning' : hour < 18 ? 'greetingDay' : 'greetingEvening'
  const firstName = viewer.value?.name.trim().split(/\s+/)[0] ?? ''

  return t(`dashboard.${key}`, { name: firstName })
})
</script>

<template>
  <PageFrame
    :title="greeting"
    :breadcrumbs="[{ label: t('nav.workspace'), to: '/' }, { label: t('dashboard.title') }]"
    :description="t('dashboard.subtitle')"
  >
    <template #actions>
      <ProjectFilter
        v-model="project"
        :projects="dashboard?.projects ?? []"
      />
    </template>

    <AppCallout
      v-if="openProposals > 0"
      variant="brand"
      icon="lightbulb"
      :description="t('ideas.dashboard', { count: openProposals }, openProposals)"
      class="dashboard-hint"
      data-zen="hide"
    >
      <div class="wa-cluster wa-gap-s dashboard-hint-actions">
        <wa-button
          size="s"
          variant="brand"
          @click="navigateTo({ path: '/ideas', query: { filter: 'for-me' } })"
        >
          {{ t('ideas.dashboardOpen') }}
        </wa-button>
      </div>
    </AppCallout>

    <AppCallout
      v-if="showAgentHint"
      variant="brand"
      :description="t('agents.hint.dashboard')"
      class="dashboard-hint"
      data-zen="hide"
    >
      <div class="wa-cluster wa-gap-s dashboard-hint-actions">
        <wa-button
          size="s"
          variant="brand"
          @click="navigateTo('/admin/agents')"
        >
          {{ t('agents.hint.open') }}
        </wa-button>
        <wa-button
          size="s"
          variant="neutral"
          appearance="plain"
          @click="hintDismissed = true"
        >
          {{ t('agents.hint.dismiss') }}
        </wa-button>
      </div>
    </AppCallout>

    <div class="dashboard-columns">
      <wa-card>
        <h2
          slot="header"
          class="wa-heading-m"
        >
          {{ t('dashboard.myOpenTasks') }}
        </h2>

        <wa-skeleton
          v-if="loading && !dashboard"
          effect="sheen"
          class="dashboard-skeleton"
        ></wa-skeleton>
        <EmptyState
          v-else-if="!myOpenTasks.length"
          icon="square-check"
          :description="t('dashboard.noOpenTasks')"
          size="sm"
          bare
        />
        <ul
          v-else
          class="dashboard-list wa-list-plain"
        >
          <li
            v-for="task in myOpenTasks"
            :key="task.id"
          >
            <NuxtLink
              :to="`/projects/${task.todo.milestone.project.id}/kanban?task=${task.id}`"
              class="dashboard-row"
            >
              <ItemIcon
                :name="task.icon"
                fallback="square-check"
                class="dashboard-icon"
              />
              <span class="dashboard-text">
                <span class="dashboard-title">{{ task.title }}</span>
                <span class="dashboard-sub">{{ task.todo.milestone.project.name }} · {{ task.todo.title }}</span>
              </span>
              <span class="dashboard-meta">
                <StatusBadge :status="task.status" />
                <DueDate :date="task.dueDate" />
              </span>
            </NuxtLink>
          </li>
        </ul>
      </wa-card>

      <wa-card data-zen="hide">
        <h2
          slot="header"
          class="wa-heading-m"
        >
          {{ t('dashboard.upcomingTodos') }}
        </h2>

        <wa-skeleton
          v-if="loading && !dashboard"
          effect="sheen"
          class="dashboard-skeleton"
        ></wa-skeleton>
        <EmptyState
          v-else-if="!upcomingTodos.length"
          icon="list-check"
          :description="t('dashboard.noUpcomingTodos')"
          size="sm"
          bare
        />
        <ul
          v-else
          class="dashboard-list wa-list-plain"
        >
          <li
            v-for="todo in upcomingTodos"
            :key="todo.id"
          >
            <NuxtLink
              :to="`/projects/${todo.milestone.project.id}`"
              class="dashboard-row"
            >
              <ItemIcon
                :name="todo.icon"
                fallback="list-check"
                class="dashboard-icon"
              />
              <span class="dashboard-text">
                <span class="dashboard-title">{{ todo.title }}</span>
                <span class="dashboard-sub">{{ todo.milestone.project.name }} · {{ todo.milestone.title }}</span>
              </span>
              <DueDate :date="todo.dueDate" />
            </NuxtLink>
          </li>
        </ul>
      </wa-card>
    </div>

    <wa-card data-zen="hide">
      <div
        slot="header"
        class="wa-split wa-gap-s"
      >
        <h2 class="wa-heading-m">
          {{ t('dashboard.projects') }}
        </h2>
        <div class="wa-cluster wa-gap-xs">
          <wa-button
            v-if="can('PROJECTS_CREATE')"
            appearance="outlined"
            variant="neutral"
            @click="showCreate"
          >
            <wa-icon
              slot="start"
              name="folder-plus"
            ></wa-icon>
            {{ t('projects.create.open') }}
          </wa-button>
          <wa-button
            href="/projects"
            appearance="plain"
            variant="brand"
            @click.prevent="navigateTo('/projects')"
          >
            {{ t('dashboard.allProjects') }}
            <wa-icon
              slot="end"
              name="arrow-right"
            ></wa-icon>
          </wa-button>
        </div>
      </div>

      <wa-skeleton
        v-if="loading && !dashboard"
        effect="sheen"
        class="dashboard-skeleton"
      ></wa-skeleton>
      <EmptyState
        v-else-if="!projects.length"
        icon="folder-open"
        :description="t('projects.none')"
        size="sm"
        bare
      />
      <ul
        v-else
        class="dashboard-projects wa-list-plain"
      >
        <li
          v-for="item in projects"
          :key="item.id"
        >
          <NuxtLink
            :to="`/projects/${item.id}`"
            class="dashboard-project"
          >
            <span class="dashboard-title">{{ item.name }}</span>
            <wa-progress-bar
              :value="item.progress.percent"
              :label="t('projects.progress', { done: item.progress.done, total: item.progress.total })"
            ></wa-progress-bar>
            <span class="dashboard-sub">
              {{ t('projects.progress', { done: item.progress.done, total: item.progress.total }) }}
            </span>
          </NuxtLink>
        </li>
      </ul>
    </wa-card>
  </PageFrame>
</template>

<style scoped>
.dashboard-hint {
  margin-block-end: var(--wa-space-m);
}

.dashboard-hint-actions {
  margin-block-start: var(--wa-space-xs);
}

.dashboard-columns {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(min(100%, 24rem), 1fr));
  gap: var(--wa-space-l);
}

.dashboard-skeleton {
  block-size: 6rem;
}

.dashboard-list {
  display: flex;
  flex-direction: column;
  margin: 0;
  padding: 0;
}

.dashboard-list > li + li {
  border-block-start: var(--wa-border-width-s) var(--wa-border-style) var(--wa-color-surface-border);
}

.dashboard-row {
  display: flex;
  align-items: flex-start;
  gap: var(--wa-space-s);
  padding-block: var(--wa-space-xs);
  color: inherit;
  text-decoration: none;
}

.dashboard-row:hover .dashboard-title {
  color: var(--wa-color-brand-on-quiet);
}

.dashboard-icon {
  margin-block-start: var(--wa-space-3xs);
  font-size: var(--wa-font-size-l);
  color: var(--wa-color-brand-on-quiet);
}

.dashboard-text {
  display: flex;
  flex: 1;
  flex-direction: column;
  min-inline-size: 0;
}

.dashboard-title {
  overflow: hidden;
  font-weight: var(--wa-font-weight-semibold);
  text-overflow: ellipsis;
  white-space: nowrap;
}

.dashboard-sub {
  overflow: hidden;
  color: var(--wa-color-text-quiet);
  font-size: var(--wa-font-size-s);
  text-overflow: ellipsis;
  white-space: nowrap;
}

.dashboard-meta {
  display: flex;
  flex-direction: column;
  align-items: flex-end;
  gap: var(--wa-space-3xs);
}

.dashboard-projects {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(min(100%, 16rem), 1fr));
  gap: var(--wa-space-m);
  margin: 0;
  padding: 0;
}

.dashboard-project {
  display: flex;
  flex-direction: column;
  gap: var(--wa-space-xs);
  padding: var(--wa-space-s);
  border: var(--wa-border-width-s) var(--wa-border-style) var(--wa-color-surface-border);
  border-radius: var(--wa-border-radius-m);
  color: inherit;
  text-decoration: none;
}

.dashboard-project:hover {
  border-color: var(--wa-color-brand-border-loud);
}

.dashboard-project wa-progress-bar {
  --track-height: 0.5rem;
}
</style>
