<script setup lang="ts">
/**
 * The «i» next to a field: a short explanation behind a button, for people who need it. It opens with a touch, the mouse
 * and the keyboard (not by hovering), and closes with Escape or a choice outside.
 */
const props = defineProps<{
  /** The field it explains, for the name of the button («More about: Project»). */
  about: string
  text: string
}>()

const { t } = useI18n()
const anchorId = useId()
const open = ref(false)
const button = useTemplateRef<HTMLElement & { updateComplete?: Promise<unknown> }>('button')

/** wa-button passes no aria-expanded on: it has to stand on the button in its shadow root, as wa-dropdown does it. */
async function describeState(): Promise<void> {
  await button.value?.updateComplete
  const inner = button.value?.shadowRoot?.querySelector('[part~="base"]')

  inner?.setAttribute('aria-haspopup', 'dialog')
  inner?.setAttribute('aria-expanded', String(open.value))
}

onMounted(describeState)
watch(open, describeState)
</script>

<template>
  <span class="info-hint">
    <wa-button
      :id="anchorId"
      ref="button"
      appearance="plain"
      variant="neutral"
      size="s"
    >
      <wa-icon
        name="circle-info"
        :label="t('common.moreAbout', { name: props.about })"
      ></wa-icon>
    </wa-button>
    <wa-popover
      :for="anchorId"
      placement="top"
      @wa-show="open = true"
      @wa-hide="open = false"
    >
      <!-- Takes the focus when the popover opens, so a screen reader reads it; Escape gives the focus back. -->
      <p
        class="info-hint-text"
        tabindex="-1"
        autofocus
      >
        {{ text }}
      </p>
    </wa-popover>
  </span>
</template>

<style scoped>
.info-hint {
  flex: none;
}

.info-hint-text {
  max-inline-size: 18rem;
  margin: 0;
  font-size: var(--wa-font-size-s);
}

.info-hint-text:focus {
  outline: none;
}
</style>
