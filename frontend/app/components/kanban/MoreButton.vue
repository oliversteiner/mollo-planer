<script setup lang="ts">
import { HELP_KANBAN_MORE } from '~/composables/useKanbanBoard'

/** «Show more (102)» below the last card. An error stands in the place of the button (UX rule 26). */
defineProps<{
  label: string
  loading: boolean
  failed: boolean
}>()

const emit = defineEmits<{ more: [] }>()

const { t } = useI18n()
</script>

<template>
  <div
    v-if="failed && !loading"
    class="kanban-more-error"
    role="alert"
  >
    <span>{{ t('kanban.loadMoreError') }}</span>
    <wa-button
      size="s"
      variant="neutral"
      appearance="outlined"
      @click="emit('more')"
    >
      {{ t('common.retry') }}
    </wa-button>
  </div>
  <wa-button
    v-else
    size="s"
    variant="brand"
    appearance="plain"
    class="kanban-more"
    :data-help="HELP_KANBAN_MORE"
    :loading="loading"
    @click="emit('more')"
  >
    {{ label }}
  </wa-button>
</template>

<style scoped>
.kanban-more {
  align-self: flex-start;
}

.kanban-more-error {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: var(--wa-space-xs);
  padding: var(--wa-space-2xs);
  font-size: var(--wa-font-size-s);
}
</style>
