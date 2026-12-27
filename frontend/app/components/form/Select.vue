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
  /** A dot in this colour before the label, also in the closed field. */
  dot?: string
  /** A person: the avatar before the name, also in the closed field; agents have the word too. */
  avatar?: { name: string, src?: string | null, isAgent?: boolean }
}

const props = defineProps<{
  items: readonly FormSelectItem[]
  label?: string
  /** The label is for screen readers only (a field whose purpose is clear from where it stands). */
  hideLabel?: boolean
  hint?: string
  error?: string
  disabled?: boolean
  /** With a search field for long lists (wa-combobox instead of wa-select). */
  searchable?: boolean
  /** The field is an active filter: tinted in this colour (docs/ux-kanban.md §3.1). */
  accent?: string
}>()

const model = defineModel<string | null>({ default: null })

const chosen = computed(() => props.items.find(item => item.value === model.value))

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
    :data-accent="accent ? '' : undefined"
    :style="accent ? { '--field-accent': accent } : undefined"
    @change="onChange"
  >
    <span
      v-if="chosen?.dot"
      slot="start"
      class="form-select-dot"
      :style="{ backgroundColor: chosen.dot }"
    />
    <UserAvatar
      v-else-if="chosen?.avatar"
      slot="start"
      :name="chosen.avatar.name"
      :src="chosen.avatar.src"
      :is-agent="chosen.avatar.isAgent"
      size="xs"
    />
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
        <span
          v-if="item.dot"
          slot="start"
          class="form-select-dot"
          :style="{ backgroundColor: item.dot }"
        />
        <UserAvatar
          v-else-if="item.avatar"
          slot="start"
          :name="item.avatar.name"
          :src="item.avatar.src"
          :is-agent="item.avatar.isAgent"
          size="xs"
        />
        {{ item.label }}
        <AgentBadge
          v-if="item.avatar?.isAgent"
          class="form-select-agent"
        />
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
.form-select-dot {
  flex: none;
  inline-size: 0.625rem;
  block-size: 0.625rem;
  border-radius: 50%;
}

/* In the row of the choice (white on brand) the word has the colour of the row. */
wa-option:is(:state(current), :state(selected)) .form-select-agent {
  border-color: currentColor;
  color: inherit;
}

/* The border is 2 px and darker than the colour itself, so that it stands out in the light theme too. */
[data-accent] {
  --field-edge: color-mix(in oklab, var(--field-accent) 72%, var(--wa-color-text-normal));
}

[data-accent]::part(combobox) {
  border-color: var(--field-edge);
  background-color: color-mix(in oklab, var(--field-accent) 22%, var(--wa-color-surface-default));
  box-shadow: inset 0 0 0 1px var(--field-edge);
}

.form-select-description {
  display: block;
  color: var(--wa-color-text-quiet);
  font-size: var(--wa-font-size-s);
}
</style>
