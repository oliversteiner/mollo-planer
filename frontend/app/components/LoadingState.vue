<script setup lang="ts">
/**
 * The loading state of a place (Auftrag 114): a centred spinner with a quiet text for screen readers (`spinner`), or
 * grey placeholders in the shape of the Kanban cards (`cards`). No big grey block any more. The spinner takes only
 * the room it needs; `inline` keeps it small, in the place of a line of text, without a jump of the layout.
 */
withDefaults(defineProps<{
  variant?: 'spinner' | 'inline' | 'cards'
}>(), {
  variant: 'spinner'
})

const { t } = useI18n()
</script>

<template>
  <div
    v-if="variant === 'cards'"
    class="loading-cards"
    role="status"
    :aria-label="t('common.loading')"
  >
    <div
      v-for="column in 3"
      :key="column"
      class="loading-cards-column"
    >
      <wa-skeleton
        v-for="card in 3"
        :key="card"
        effect="sheen"
        class="loading-card"
      ></wa-skeleton>
    </div>
  </div>
  <div
    v-else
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

.loading-cards {
  display: grid;
  flex: 1;
  grid-template-columns: repeat(auto-fit, minmax(min(100%, 16rem), 1fr));
  gap: var(--wa-space-m);
}

.loading-cards-column {
  display: flex;
  flex-direction: column;
  gap: var(--wa-space-xs);
  padding: var(--wa-space-xs);
  border-radius: var(--wa-border-radius-l);
  background-color: var(--wa-color-surface-raised);
}

.loading-card {
  block-size: 5rem;
}

.loading-card::part(indicator) {
  border-radius: var(--wa-border-radius-m);
}

/* No moving sheen for people who asked for less motion. */
@media (prefers-reduced-motion: reduce) {
  .loading-card::part(indicator) {
    background: var(--wa-color-neutral-fill-normal);
    animation: none;
  }
}
</style>
