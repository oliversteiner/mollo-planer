<script setup lang="ts">
import type { AgentsQuery, AgentTemplatesQuery } from '~/graphql/generated/graphql'
import { matchesAgent, SEARCH_FROM } from '~/utils/agents'

/**
 * The tab «Agenten» (docs/ux-agenten.md 6): the active agents by name, below them «+ Agent anlegen» and the folded
 * section of the deactivated ones (the count as a pill, UX rule 6). The search field appears from 7 agents. Without any
 * agent the empty state leads to the first one: an own agent first, then the templates (6.5).
 */
type Agent = AgentsQuery['agents'][number]
type Template = AgentTemplatesQuery['agentTemplates'][number]

const props = defineProps<{
  agents: readonly Agent[]
  templates: readonly Template[]
  /** The agent that was just made (highlighted for a moment). */
  newId?: string | null
}>()

const emit = defineEmits<{
  create: [template: Template | null]
  deactivate: [agent: Agent]
  reactivate: [agent: Agent]
}>()

const { t } = useI18n()
const query = ref('')
const searchable = computed(() => props.agents.length >= SEARCH_FROM)

const matching = computed(() => {
  const word = query.value.trim()

  return [...props.agents]
    .filter(agent => !searchable.value || !word || matchesAgent(agent, word))
    .sort((a, b) => a.name.localeCompare(b.name))
})
const active = computed(() => matching.value.filter(agent => agent.isActive))
const deactivated = computed(() => matching.value.filter(agent => !agent.isActive))
</script>

<template>
  <div class="wa-stack wa-gap-m">
    <template v-if="!agents.length">
      <EmptyState
        icon="robot"
        :title="t('agents.empty.title')"
        :description="t('agents.empty.description')"
      />
      <div class="agent-empty-cards">
        <AgentTemplateCard
          variant="own"
          @use="emit('create', null)"
        />
      </div>
      <h2 class="wa-heading-m">
        {{ t('agents.empty.fromTemplate') }}
      </h2>
      <div class="agent-empty-cards">
        <AgentTemplateCard
          v-for="template in templates"
          :key="template.id"
          :template="template"
          variant="compact"
          @use="emit('create', $event)"
        />
      </div>
    </template>

    <template v-else>
      <p class="agent-intro">
        {{ t('agents.list.intro') }}
      </p>
      <FormInput
        v-if="searchable"
        v-model="query"
        type="search"
        class="agent-search"
        :label="t('agents.search')"
        hide-label
        :placeholder="t('agents.search')"
      >
        <template #start>
          <wa-icon
            slot="start"
            name="magnifying-glass"
          ></wa-icon>
        </template>
      </FormInput>
      <p
        v-if="!matching.length"
        class="agent-intro"
      >
        {{ t('agents.noMatches') }}
      </p>
      <ul
        v-if="active.length"
        class="agent-list wa-list-plain"
      >
        <AgentRow
          v-for="agent in active"
          :key="agent.id"
          :agent="agent"
          :is-new="agent.id === newId"
          @deactivate="emit('deactivate', $event)"
          @reactivate="emit('reactivate', $event)"
        />
      </ul>
      <div>
        <wa-button
          appearance="plain"
          variant="neutral"
          size="s"
          @click="emit('create', null)"
        >
          <wa-icon
            slot="start"
            name="plus"
          ></wa-icon>
          {{ t('agents.create') }}
        </wa-button>
      </div>

      <wa-details v-if="deactivated.length">
        <span slot="summary">
          <TabLabel
            :label="t('agents.deactivatedSection')"
            :count="deactivated.length"
          />
        </span>
        <ul class="agent-list wa-list-plain">
          <AgentRow
            v-for="agent in deactivated"
            :key="agent.id"
            :agent="agent"
            @deactivate="emit('deactivate', $event)"
            @reactivate="emit('reactivate', $event)"
          />
        </ul>
      </wa-details>
    </template>
  </div>
</template>

<style scoped>
.agent-intro {
  margin: 0;
  color: var(--wa-color-text-quiet);
}

.agent-search {
  max-inline-size: 24rem;
}

.agent-list {
  margin: 0;
  padding: 0;
  border: var(--wa-border-width-s) var(--wa-border-style) var(--wa-color-surface-border);
  border-radius: var(--wa-border-radius-l);
}

.agent-empty-cards {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(16rem, 1fr));
  gap: var(--wa-space-m);
}
</style>
