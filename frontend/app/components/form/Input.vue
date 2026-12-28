<script setup lang="ts">
defineOptions({ inheritAttrs: false })

/**
 * Single-line field (wa-input) with v-model, label, hint and a message from
 * the server. All other attributes (type, name, autocomplete, placeholder,
 * required, autofocus, ...) go to the wa-input. The message is shown under
 * the field in place of the hint; the field is marked as invalid for
 * screen readers. The slot `start` takes an icon (`<wa-icon slot="start">`).
 */
const props = defineProps<{
  label?: string
  /** The label is for screen readers only (a field whose purpose is clear from where it stands). */
  hideLabel?: boolean
  hint?: string
  /** Validation message (for example from useServerForm). */
  error?: string
  /** Marked as wrong while the message stands somewhere else (a list of a whole table). */
  invalid?: boolean
}>()

const model = defineModel<string>({ default: '' })

/**
 * Date and time fields always show the browser's own placeholder
 * (dd.mm.yyyy). The theme floats the label above only when the field has a
 * placeholder, so an empty one keeps it out of the way (docs/fix-m1-abnahme.md F3.10).
 */
const DATE_TYPES = ['date', 'time', 'datetime-local', 'month', 'week']
const attrs = useAttrs()
function forwardedAttrs() {
  // Placeholder and autofocus go on as attributes (below), not as properties.
  const { type: _type, placeholder: _placeholder, autofocus: _autofocus, ...rest } = attrs
  return rest
}
function keepsLabelAbove() {
  return DATE_TYPES.includes(String(attrs.type ?? '')) && attrs.placeholder === undefined
}
/**
 * The theme keeps the label above the field only while the host has a `placeholder` attribute. Vue sets `placeholder`
 * as a property of the wa-input, which leaves no attribute: the label then sat inside the empty field on top of the
 * placeholder (Auftrag 141 B). So the placeholder is always written as an attribute.
 */
function placeholderAttr(): string | undefined {
  if (keepsLabelAbove()) {
    return ''
  }

  return typeof attrs.placeholder === 'string' ? attrs.placeholder : undefined
}
/**
 * wa-dialog looks for [autofocus] once it is open. As a property, which Vue would set, it leaves no attribute, and the focus
 * stayed on the dialog instead of the first field (Auftrag 151, T8).
 */
function autofocusAttr(): string | undefined {
  return attrs.autofocus === undefined || attrs.autofocus === false ? undefined : ''
}
const shownError = computed(() => props.error || (incomplete.value ? t('form.dateIncomplete') : ''))
const showsPassword = ref(false)
function isPassword() {
  return attrs.type === 'password'
}
function inputType() {
  return isPassword() && showsPassword.value ? 'text' : attrs.type
}

/**
 * A date that is only partly typed (for example just the month) gives the
 * value "" and `validity.badInput`. It must never be dropped silently: the
 * field shows an error and is invalid for the form, so saving is blocked
 * until the date is complete or cleared (F1).
 */
const { t } = useI18n()
const incomplete = ref(false)
type Validatable = HTMLElement & { validity?: ValidityState, setCustomValidity?: (message: string) => void }
function checkIncomplete(target: Validatable): void {
  if (!DATE_TYPES.includes(String(attrs.type ?? ''))) {
    return
  }
  // The wa-input does not pass badInput on; the input in its shadow root knows it.
  const inner = target.shadowRoot?.querySelector('input')
  incomplete.value = target.validity?.badInput === true || inner?.validity.badInput === true
  target.setCustomValidity?.(incomplete.value ? t('form.dateIncomplete') : '')
}

function onInput(event: Event) {
  const target = event.target as HTMLInputElement
  model.value = target.value
  checkIncomplete(target)
}

/**
 * An empty date field that is only partly typed fires no input event (the value stays ""): look again when the
 * field is left, changed or confirmed with Enter, before the form is sent.
 */
function onCheck(event: Event) {
  checkIncomplete(event.currentTarget as Validatable)
}

/** The server or the form changed the value (reset, other date): the old warning no longer applies. */
const field = useTemplateRef<Validatable>('field')
watch(model, (value) => {
  if (value !== '' && incomplete.value) {
    incomplete.value = false
    field.value?.setCustomValidity?.('')
  }
})

function togglePasswordVisibility(): void {
  showsPassword.value = !showsPassword.value
}
</script>

<template>
  <wa-input
    ref="field"
    :value="model"
    :type="inputType()"
    :label="label"
    :placeholder.attr="placeholderAttr()"
    :autofocus.attr="autofocusAttr()"
    :class="{ 'wa-visually-hidden-label': hideLabel }"
    :hint="shownError ? undefined : hint"
    :aria-invalid="shownError || invalid ? 'true' : undefined"
    :data-invalid="shownError || invalid ? '' : undefined"
    v-bind="forwardedAttrs()"
    @input="onInput"
    @change="onCheck"
    @blur="onCheck"
    @keydown.enter="onCheck"
  >
    <slot name="start" />
    <wa-button
      v-if="isPassword()"
      slot="end"
      type="button"
      appearance="plain"
      variant="neutral"
      size="small"
      :title="showsPassword ? t('form.hidePassword') : t('form.showPassword')"
      @click.prevent.stop="togglePasswordVisibility"
    >
      <wa-icon
        :name="showsPassword ? 'eye-slash' : 'eye'"
        :label="showsPassword ? t('form.hidePassword') : t('form.showPassword')"
      ></wa-icon>
    </wa-button>
    <span
      v-if="shownError"
      slot="hint"
      data-form-error
    >{{ shownError }}</span>
  </wa-input>
</template>
