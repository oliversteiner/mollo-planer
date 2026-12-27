<script setup lang="ts">
import { matchesSearch } from '#layers/core/app/utils/text-search'
import { contactName, type Contact } from '../../utils/contact'

/**
 * Choice of one contact from a long list: a field that searches, and the hits below it (combobox pattern of the ARIA
 * practices: arrow keys, Enter, Escape). The field is a native input, because only then it can point at the hit for
 * screen readers, and because the combobox of Web Awesome is not in the free edition.
 */
const props = defineProps<{
  contacts: readonly Contact[]
  label: string
  hint?: string
  error?: string
  disabled?: boolean
}>()

/** The id of the contact, null for none. */
const model = defineModel<string | null>({ default: null })

const { t } = useI18n()
const id = useId()
const text = ref('')
const open = ref(false)
const active = ref(-1)

const chosen = computed(() => props.contacts.find(contact => contact.id === model.value) ?? null)
const hits = computed(() => {
  // The name of the choice is no search: whoever opens the field sees all contacts.
  const query = chosen.value && text.value === contactName(chosen.value) ? '' : text.value

  return props.contacts.filter(contact => matchesSearch(query, [contact.company ?? '', contact.name, contact.city]))
})

watch(chosen, () => reset(), { immediate: true })

function reset(): void {
  text.value = chosen.value ? contactName(chosen.value) : ''
  open.value = false
  active.value = -1
}

function choose(contact: Contact): void {
  model.value = contact.id
  text.value = contactName(contact)
  open.value = false
  active.value = -1
}

function onInput(event: Event): void {
  text.value = (event.target as HTMLInputElement).value
  open.value = true
  active.value = -1
}

/** An empty field means no contact; anything else that was not chosen goes back to the choice. */
function onBlur(): void {
  if (text.value.trim() === '') {
    model.value = null
  }

  reset()
}

function onKeydown(event: KeyboardEvent): void {
  if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
    event.preventDefault()

    if (!open.value) {
      open.value = true
    }

    const count = hits.value.length
    const step = event.key === 'ArrowDown' ? 1 : -1
    active.value = count === 0 ? -1 : active.value === -1 ? (step === 1 ? 0 : count - 1) : (active.value + step + count) % count
    void nextTick(() => document.getElementById(`${id}-${active.value}`)?.scrollIntoView({ block: 'nearest' }))
  } else if (event.key === 'Enter' && open.value) {
    // Enter takes the hit; it must not send the form around the field.
    event.preventDefault()
    const hit = hits.value[active.value]

    if (hit) {
      choose(hit)
    }
  } else if (event.key === 'Escape' && open.value) {
    // Only the list closes, not the dialog around it.
    event.preventDefault()
    event.stopPropagation()
    reset()
  }
}
</script>

<template>
  <div class="contact-select">
    <label :for="id">{{ label }}</label>
    <input
      :id="id"
      type="text"
      role="combobox"
      autocomplete="off"
      aria-autocomplete="list"
      :aria-expanded="open"
      :aria-controls="`${id}-list`"
      :aria-activedescendant="open && active >= 0 ? `${id}-${active}` : undefined"
      :aria-describedby="error || hint ? `${id}-hint` : undefined"
      :aria-invalid="error ? 'true' : undefined"
      :disabled="disabled"
      :value="text"
      @input="onInput"
      @click="open = true"
      @keydown="onKeydown"
      @blur="onBlur"
    >
    <ul
      v-show="open"
      :id="`${id}-list`"
      role="listbox"
      class="contact-select-list wa-list-plain"
      :aria-label="label"
    >
      <li
        v-for="(contact, index) in hits"
        :id="`${id}-${index}`"
        :key="contact.id"
        role="option"
        class="contact-select-option"
        :class="{ 'is-active': index === active }"
        :aria-selected="contact.id === model"
        @mousedown.prevent
        @click="choose(contact)"
      >
        {{ contactName(contact) }}
        <span class="contact-select-meta">{{ [contact.company ? contact.name : null, contact.city].filter(Boolean).join(' · ') }}</span>
      </li>
    </ul>
    <p
      v-if="open && hits.length === 0"
      role="status"
      class="contact-select-meta contact-select-hint"
    >
      {{ t('addressbook.noneFound') }}
    </p>
    <p
      v-if="error || hint"
      :id="`${id}-hint`"
      class="contact-select-meta contact-select-hint"
      :data-form-error="error ? '' : undefined"
    >
      {{ error || hint }}
    </p>
  </div>
</template>

<style scoped>
.contact-select {
  position: relative;
}

.contact-select-list {
  position: absolute;
  z-index: 1;
  overflow-y: auto;
  inline-size: 100%;
  max-block-size: 16rem;
  margin: var(--wa-space-3xs) 0 0;
  padding: var(--wa-space-2xs);
  border: var(--wa-border-width-s) var(--wa-border-style) var(--wa-color-surface-border);
  border-radius: var(--wa-border-radius-m);
  background: var(--wa-color-surface-raised);
  box-shadow: var(--wa-shadow-m);
}

.contact-select-list:empty {
  display: none;
}

.contact-select-option {
  padding: var(--wa-space-xs) var(--wa-space-s);
  border-radius: var(--wa-border-radius-s);
  cursor: pointer;
}

.contact-select-option:hover,
.contact-select-option.is-active {
  background: var(--wa-color-neutral-fill-normal);
}

.contact-select-meta {
  color: var(--wa-color-text-quiet);
  font-size: var(--wa-font-size-s);
}

.contact-select-hint {
  margin: var(--wa-space-2xs) 0 0;
}
</style>
