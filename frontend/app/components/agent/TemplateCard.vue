<script setup lang="ts">
import type { ActionMenuItem } from '~/components/ActionMenu.vue'
import type { AgentTemplatesQuery } from '~/graphql/generated/graphql'

/**
 * The card of a template (docs/ux-agenten.md 8.1): name, badges, the whole description (never cut; cards of a row are
 * equally high, the button and the menu stand at the bottom), model and number of agents. `compact` is the card in the
 * empty state of the list (no number, no menu); `own` is the card «Eigenen Agenten anlegen» that comes before them.
 */
type Template = AgentTemplatesQuery['agentTemplates'][number]

const props = defineProps<{
  template?: Template
  variant?: 'full' | 'compact' | 'own'
}>()

const emit = defineEmits<{
  use: [template: Template | null]
  edit: [template: Template]
  duplicate: [template: Template]
  reset: [template: Template]
  delete: [template: Template]
}>()

const { t } = useI18n()
const variant = computed(() => props.variant ?? 'full')

const items = computed<ActionMenuItem[][]>(() => {
  const template = props.template

  if (!template) {
    return []
  }
  const main: ActionMenuItem[] = [
    { label: t('agents.templates.edit'), icon: 'pen', onSelect: () => emit('edit', template) },
    { label: t('agents.templates.duplicate'), icon: 'copy', onSelect: () => emit('duplicate', template) }
  ]

  if (template.isBuiltin && template.isModified) {
    main.push({ label: t('agents.templates.reset'), icon: 'rotate-left', onSelect: () => emit('reset', template) })
  }

  return template.isBuiltin ? [main] : [main, [{ label: t('agents.templates.delete'), icon: 'trash', color: 'error', onSelect: () => emit('delete', template) }]]
})
</script>

<template>
  <wa-card class="template-card">
    <div class="template-body">
      <div class="template-head">
        <h3 class="template-name">
          {{ variant === 'own' ? t('agents.empty.own.title') : template?.name }}
        </h3>
        <div
          v-if="template"
          class="template-badges"
        >
          <wa-badge
            :variant="template.isBuiltin ? 'neutral' : 'brand'"
            :appearance="template.isBuiltin ? 'filled' : 'outlined'"
          >
            {{ template.isBuiltin ? t('agents.templates.builtin') : t('agents.templates.custom') }}
          </wa-badge>
          <wa-badge
            v-if="template.isBuiltin && template.isModified"
            variant="warning"
            appearance="outlined"
          >
            {{ t('agents.templates.changed') }}
          </wa-badge>
        </div>
      </div>
      <p
        v-if="variant !== 'own' && template?.roleLabel"
        class="template-role"
      >
        {{ template.roleLabel }}
      </p>
      <p class="template-text">
        {{ variant === 'own' ? t('agents.empty.own.text') : template?.description }}
      </p>
      <p
        v-if="template"
        class="template-meta"
      >
        {{ modelName(template.defaultModel) }}<template v-if="variant === 'full' && template.agentCount > 0">
          · {{ t('agents.templates.usage', { count: template.agentCount }, template.agentCount) }}
        </template>
      </p>
      <div class="template-actions">
        <wa-button
          v-if="variant === 'own'"
          variant="brand"
          @click="emit('use', null)"
        >
          <wa-icon
            slot="start"
            name="plus"
          ></wa-icon>
          {{ t('agents.create') }}
        </wa-button>
        <wa-button
          v-else-if="template"
          variant="neutral"
          appearance="outlined"
          class="template-use"
          :aria-label="t('agents.templates.useLabel', { name: template.name })"
          @click="emit('use', template)"
        >
          {{ t('agents.templates.use') }}
        </wa-button>
        <ActionMenu
          v-if="template && variant === 'full'"
          :items="items"
          :label="t('agents.templates.menu', { name: template.name })"
          size="m"
        />
      </div>
    </div>
  </wa-card>
</template>

<style scoped>
.template-card {
  display: flex;
  block-size: 100%;
}

.template-card::part(body) {
  display: flex;
  flex: 1;
}

.template-body {
  display: flex;
  flex: 1;
  flex-direction: column;
  gap: var(--wa-space-s);
}

.template-head {
  display: flex;
  flex-wrap: wrap;
  align-items: flex-start;
  justify-content: space-between;
  gap: var(--wa-space-xs);
}

.template-name {
  margin: 0;
  font-size: var(--wa-font-size-l);
}

.template-badges {
  display: flex;
  flex-wrap: wrap;
  gap: var(--wa-space-2xs);
}

.template-text {
  flex: 1;
  margin: 0;
}

.template-role {
  margin: 0;
  color: var(--wa-color-text-quiet);
  font-size: var(--wa-font-size-s);
}

.template-meta {
  margin: 0;
  color: var(--wa-color-text-quiet);
  font-size: var(--wa-font-size-s);
}

.template-actions {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: var(--wa-space-s);
}

.template-use {
  white-space: nowrap;
}
</style>
