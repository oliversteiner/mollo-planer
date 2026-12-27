<script setup lang="ts">
import { HELP_KANBAN_VIEW } from '~/composables/useKanbanGroups'

/** «View»: group the board by todo, and expand or collapse all rows at once. */
defineProps<{ grouped: boolean }>()

const emit = defineEmits<{ group: [on: boolean], expandAll: [], collapseAll: [] }>()

const { t } = useI18n()

function onSelect(event: CustomEvent<{ item: HTMLElement & { value: string, checked: boolean } }>): void {
  const { item } = event.detail

  if (item.value === 'group') {
    emit('group', item.checked)
  } else if (item.value === 'expand') {
    emit('expandAll')
  } else {
    emit('collapseAll')
  }
}
</script>

<template>
  <wa-dropdown @wa-select="onSelect">
    <wa-button
      slot="trigger"
      appearance="outlined"
      variant="neutral"
      with-caret
      class="kanban-view"
      :data-help="HELP_KANBAN_VIEW"
    >
      {{ t('kanban.view.label') }}
    </wa-button>
    <wa-dropdown-item
      type="checkbox"
      value="group"
      :checked="grouped"
    >
      {{ t('kanban.view.group') }}
    </wa-dropdown-item>
    <template v-if="grouped">
      <wa-divider></wa-divider>
      <wa-dropdown-item value="expand">
        {{ t('kanban.view.expandAll') }}
      </wa-dropdown-item>
      <wa-dropdown-item value="collapse">
        {{ t('kanban.view.collapseAll') }}
      </wa-dropdown-item>
    </template>
  </wa-dropdown>
</template>
