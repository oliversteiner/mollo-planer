<script setup lang="ts">
/**
 * The field «Commit» of a task (Auftrag 87): a hash, or «Ohne Commit» (stored as none) for a done task that has none.
 * No capital at the start of a sentence, no autocorrect and no spell check (the iPad would write «None»; the server
 * takes «None» and a hash in capitals too). The button «Ohne Commit» is there only where none is allowed: done tasks.
 * `change` comes when the field is left or the button is chosen, for a caller that saves on that.
 */
const props = defineProps<{
  modelValue: string
  error?: string
  /** Defaults to «Commit». */
  label?: string
  /** Defaults to the hint of the single commit field. */
  hint?: string
  /** none is allowed only for done tasks (UX rule 3: otherwise the button is not shown). */
  canNone: boolean
}>()

const emit = defineEmits<{
  'update:modelValue': [value: string]
  'change': [value: string]
}>()

const { t } = useI18n()

const showNoneButton = computed(() => props.canNone && props.modelValue.trim().toLowerCase() !== 'none')

function chooseNone() {
  emit('update:modelValue', 'none')
  emit('change', 'none')
}
</script>

<template>
  <div class="commit-field wa-stack wa-gap-2xs">
    <FormInput
      :model-value="modelValue"
      name="commit"
      class="commit-input"
      autocapitalize="off"
      autocorrect="off"
      spellcheck="false"
      :label="label ?? t('task.commit.label')"
      :hint="hint ?? (canNone ? t('task.commit.hintDone') : t('task.commit.hint'))"
      :error="error"
      @update:model-value="emit('update:modelValue', $event)"
      @change="(event: Event) => emit('change', (event.target as HTMLInputElement).value)"
    />
    <div v-if="showNoneButton">
      <wa-button
        size="small"
        appearance="outlined"
        variant="neutral"
        data-commit-none
        @click="chooseNone"
      >
        {{ t('task.commit.none') }}
      </wa-button>
    </div>
  </div>
</template>

<style scoped>
.commit-input::part(input) {
  font-family: var(--wa-font-family-code);
}
</style>
