<script setup lang="ts">
/**
 * The loading state of a place (Auftrag 114): a centred spinner with a quiet text for screen readers (`spinner`).
 * No grey placeholders anywhere. The spinner takes only the room it needs; `inline` keeps it small, in the place
 * of a line of text, without a jump of the layout.
 */
withDefaults(defineProps<{
  variant?: 'spinner' | 'inline'
}>(), {
  variant: 'spinner'
})

const { t } = useI18n()
</script>

<template>
  <div
    class="loading-state"
    :data-variant="variant"
    role="status"
  >
    <wa-spinner></wa-spinner>
    <span class="loading-state-text">{{ t('common.loading') }}</span>
  </div>
</template>

<style scoped>
.loading-state {
  display: flex;
  align-items: center;
  justify-content: center;
  gap: var(--wa-space-s);
  padding-block: var(--wa-space-xl);
  color: var(--wa-color-text-quiet);
  font-size: var(--wa-font-size-xl);
}

.loading-state[data-variant='inline'] {
  justify-content: flex-start;
  padding-block: var(--wa-space-2xs);
}

/* The spinner says it by itself; the text is for screen readers (and stays short). */
.loading-state-text {
  position: absolute;
  inline-size: 1px;
  block-size: 1px;
  overflow: hidden;
  clip-path: inset(50%);
  white-space: nowrap;
}
</style>
