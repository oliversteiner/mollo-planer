<script setup lang="ts">
/**
 * Status of a task (Kanban column: IDEA, PLANNED, OPEN, IN_PROGRESS, REVIEW, DONE) or of
 * a milestone/todo (OPEN, DONE). The colours are those of the board (assets/css/status.css).
 */
defineProps<{ status: 'IDEA' | 'PLANNED' | 'OPEN' | 'IN_PROGRESS' | 'REVIEW' | 'DONE' }>()

const { t } = useI18n()
</script>

<template>
  <wa-badge
    appearance="filled"
    class="status-badge status-colors"
    :data-status="status"
  >
    {{ t(`status.${status}`) }}
  </wa-badge>
</template>

<style scoped>
.status-badge {
  --wa-color-fill-normal: var(--status-fill);
  --wa-color-on-normal: var(--status-text);
}

/* Paler than the head of the column, which would disappear on the page with this fill. */
:root:not(.wa-dark) .status-badge[data-status='OPEN'] {
  --status-fill: var(--wa-color-gray-90);
  --status-text: var(--wa-color-gray-30);
}
</style>
