<script setup lang="ts">
import { SEARCH_FROM } from '~/utils/agents'

/**
 * The projects of an agent as a list with tick boxes (docs/ux-agenten.md 7.3, 11): ticked = the agent is a member
 * (role fixed as «Agent»). Used on the page of an agent and in the dialog «Agent anlegen»; nothing is saved here, the
 * owner decides when. Filter field only from 7 projects (UX rule 7); a filter hides rows, the choice stays.
 */
const props = withDefaults(defineProps<{
  /** The projects that can be chosen: not archived, the viewer may manage members. */
  projects: readonly { id: string, name: string }[]
  /** Error text per project id (a change that failed). */
  errors?: Readonly<Record<string, string>>
  /** Height limit of the list (CSS length): the list scrolls beyond it. */
  maxHeight?: string
  disabled?: boolean
  /** Accessible name of the list. */
  label: string
}>(), {
  errors: () => ({}),
  maxHeight: '16rem',
  disabled: false
})

const selected = defineModel<string[]>({ default: () => [] })

const { t } = useI18n()
const query = ref('')
const searchable = computed(() => props.projects.length >= SEARCH_FROM)

const sorted = computed(() => [...props.projects].sort((a, b) => a.name.localeCompare(b.name)))
const shown = computed(() => {
  const word = query.value.trim().toLocaleLowerCase()

  return word && searchable.value ? sorted.value.filter(project => project.name.toLocaleLowerCase().includes(word)) : sorted.value
})

function toggle(id: string, checked: boolean): void {
  selected.value = checked ? [...selected.value.filter(entry => entry !== id), id] : selected.value.filter(entry => entry !== id)
}
</script>

<template>
  <div class="wa-stack wa-gap-s">
    <FormInput
      v-if="searchable"
      v-model="query"
      type="search"
      :label="t('agents.projects.filter')"
      hide-label
      :placeholder="t('agents.projects.filter')"
    >
      <template #start>
        <wa-icon
          slot="start"
          name="magnifying-glass"
        ></wa-icon>
      </template>
    </FormInput>
    <p
      v-if="!projects.length"
      class="agent-projects-empty"
    >
      {{ t('agents.projects.empty') }}
    </p>
    <ul
      v-else
      class="agent-projects wa-list-plain"
      :style="{ maxBlockSize: maxHeight }"
      :aria-label="label"
    >
      <li
        v-for="project in shown"
        :key="project.id"
        class="agent-project"
      >
        <wa-checkbox
          :checked="selected.includes(project.id)"
          :disabled="disabled"
          :aria-invalid="errors[project.id] ? 'true' : undefined"
          @change="toggle(project.id, ($event.target as HTMLInputElement).checked)"
        >
          {{ project.name }}
        </wa-checkbox>
        <p
          v-if="errors[project.id]"
          class="agent-project-error"
          role="alert"
        >
          {{ t('agents.projects.rowError', { message: errors[project.id] }) }}
        </p>
      </li>
    </ul>
  </div>
</template>

<style scoped>
.agent-projects {
  display: flex;
  flex-direction: column;
  gap: var(--wa-space-xs);
  margin: 0;
  padding: var(--wa-space-s);
  overflow-y: auto;
  border: var(--wa-border-width-s) var(--wa-border-style) var(--wa-color-surface-border);
  border-radius: var(--wa-border-radius-m);
}

.agent-project {
  min-block-size: 2rem;
}

.agent-project-error {
  margin: var(--wa-space-3xs) 0 0;
  padding-inline-start: var(--wa-space-xl);
  color: var(--wa-color-danger-on-quiet);
  font-size: var(--wa-font-size-s);
}

.agent-projects-empty {
  margin: 0;
  color: var(--wa-color-text-quiet);
}

@media (max-width: 40em) {
  .agent-project {
    min-block-size: 2.75rem;
    display: flex;
    flex-direction: column;
    justify-content: center;
  }
}
</style>
