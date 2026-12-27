<script setup lang="ts">
/** Choice from a list (wa-select, or wa-combobox with `searchable`) with v-model, label, hint and message; see FormInput. */
export interface FormSelectItem {
  label: string
  value: string
  /** A quiet second line under the label (the label alone is shown in the closed field). */
  description?: string
  disabled?: boolean
  /** Items with the same group stand together under this title, after a line; '' gives the line alone. */
  group?: string
}

defineProps<{
  items: readonly FormSelectItem[]
  label?: string
  /** The label is for screen readers only (a field whose purpose is clear from where it stands). */
  hideLabel?: boolean
  hint?: string
  error?: string
  disabled?: boolean
  /** With a search field for long lists (wa-combobox instead of wa-select). */
  searchable?: boolean
}>()

const model = defineModel<string | null>({ default: null })

function onChange(event: Event) {
  model.value = (event.target as HTMLSelectElement).value
}
</script>

<template>
  <component
    :is="searchable ? 'wa-combobox' : 'wa-select'"
    :value="model ?? ''"
    :label="label"
    :class="{ 'wa-visually-hidden-label': hideLabel }"
    :disabled="disabled"
    :hint="error ? undefined : hint"
    :aria-invalid="error ? 'true' : undefined"
    :data-invalid="error ? '' : undefined"
    @change="onChange"
  >
    <template
      v-for="(item, index) in items"
      :key="item.value"
    >
      <template v-if="item.group !== undefined && item.group !== items[index - 1]?.group">
        <wa-divider></wa-divider>
        <small v-if="item.group">{{ item.group }}</small>
      </template>
      <wa-option
        :value="item.value"
        :label="item.label"
        :disabled="item.disabled"
      >
        {{ item.label }}
        <span
          v-if="item.description"
          class="form-select-description"
        >{{ item.description }}</span>
      </wa-option>
    </template>
    <span
      v-if="error"
      slot="hint"
      data-form-error
    >{{ error }}</span>
  </component>
</template>

<style scoped>
.form-select-description {
  display: block;
  color: var(--wa-color-text-quiet);
  font-size: var(--wa-font-size-s);
}
</style>
