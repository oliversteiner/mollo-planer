<script setup lang="ts">
/**
 * The quiet notice «a new version is available» (Auftrag 115 B). The layout announces it to screen readers. Pages with
 * useUnsavedChanges keep the browser's own question on reload.
 */
const { t } = useI18n()

function reload(): void {
  window.location.reload()
}
</script>

<template>
  <div
    slot="banner"
    class="new-version"
    data-zen="hide"
  >
    <AppCallout variant="brand">
      <div class="wa-cluster wa-gap-s wa-align-items-center">
        <span>{{ t('newVersion.text') }}</span>
        <wa-button
          size="s"
          appearance="outlined"
          variant="neutral"
          @click="reload"
        >
          {{ t('newVersion.reload') }}
        </wa-button>
      </div>
    </AppCallout>
  </div>
</template>

<style scoped>
.new-version {
  padding: var(--wa-space-2xs) var(--wa-space-m);
}
</style>
