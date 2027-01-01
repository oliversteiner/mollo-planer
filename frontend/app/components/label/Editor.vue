<script setup lang="ts">
import type { LabelField, LabelRow, LabelLocale } from '~/utils/labels'
import { LABEL_COLORS, LABEL_LOCALES, MAX_LABELS, labelProblems, newRow, shownKey, MAX_KEY_LENGTH } from '~/utils/labels'

/**
 * The labels of a project or a template in their order: a key, a name per
 * language (all optional), a category, a colour,
 * moving and removing. The rows are the caller's (v-model); a label that
 * exists keeps its key, however it is renamed; a new one shows the key it will get
 * (from its English name) and takes another one if a person types it.
 * Messages stand together under the list; the fields concerned are marked (Auftrag 129).
 * In a dialog they move to the fixed area above the buttons (problemsTo), so that they are never cut off (Auftrag 148).
 */
const props = defineProps<{
  /** The language of the project or the template: a key may come from its name. */
  required: LabelLocale
  /** A message about the list from the server (keys like "labels" or "labels.2.names.de"). */
  errors?: Record<string, string>
  /** Where the messages are shown instead of under the list, e.g. above the buttons of a dialog. */
  problemsTo?: HTMLElement | null
}>()

const rows = defineModel<LabelRow[]>({ default: () => [] })

const { t } = useI18n()

const colorItems = computed(() => LABEL_COLORS.map(color => ({ label: t(`labels.colors.${color}`), value: color })))

function addRow(): void {
  rows.value = [...rows.value, newRow(rows.value)]
}

function move(index: number, by: -1 | 1): void {
  const next = [...rows.value]
  const [row] = next.splice(index, 1)
  next.splice(index + by, 0, row!)
  rows.value = next
}

function remove(index: number): void {
  rows.value = rows.value.filter((_, position) => position !== index)
}

function setKey(row: LabelRow, value: string): void {
  row.keyDraft = value
}

function label(row: LabelRow, index: number): string {
  return row.names[props.required] || row.key || String(index + 1)
}

const listError = computed(() => props.errors?.labels)

/** Which rows and fields were left; after an attempt to save, all of them count. */
const left = ref(new Set<string>())
const tried = ref(false)

function leave(row: LabelRow, field: LabelField): void {
  left.value = new Set(left.value).add(`${row.uid}:${field}`)
}

const problems = computed(() => labelProblems(rows.value, props.required)
  .filter(problem => tried.value || problem.uids.some(uid => left.value.has(`${uid}:${problem.field}`))))

/** The messages of the server for single fields (labels.N.key, labels.N.names.de, labels.N.names). */
const serverProblems = computed(() => Object.entries(props.errors ?? {}).flatMap(([path, message]) => {
  const match = /^labels\.(\d+)\.(key|names)(?:\.(\w+))?$/.exec(path)
  const row = match ? rows.value[Number(match[1])] : undefined

  if (!match || !row) {
    return []
  }
  const field = (match[2] === 'key' ? 'key' : match[3]?.toUpperCase() ?? props.required) as LabelField

  return [{ uid: row.uid, field, number: Number(match[1]) + 1, message }]
}))

const messages = computed(() => [
  ...problems.value.map(problem => t(`labels.problems.${problem.kind}`, { number: problem.number, value: problem.value })),
  ...serverProblems.value.map(problem => t('labels.problems.server', { number: problem.number, message: problem.message }))
])

function isInvalid(row: LabelRow, field: LabelField): boolean {
  return problems.value.some(problem => problem.field === field && problem.uids.includes(row.uid))
    || serverProblems.value.some(problem => problem.field === field && problem.uid === row.uid)
}

const root = useTemplateRef<HTMLElement>('root')

/** Before saving: shows every message and goes to the first wrong field. True when there is none. */
function validate(): boolean {
  tried.value = true

  if (labelProblems(rows.value, props.required).length === 0) {
    return true
  }
  void nextTick(async () => {
    const field = root.value?.querySelector<HTMLElement & { updateComplete?: Promise<unknown> }>('wa-input[data-invalid]')

    // The field draws its input a tick later; without one there is nothing to focus yet.
    await field?.updateComplete
    if (field?.shadowRoot?.querySelector('input')) {
      field.focus()
    }
  })

  return false
}

defineExpose({ validate })
</script>

<template>
  <div
    ref="root"
    class="wa-stack wa-gap-xs"
  >
    <FormField
      :label="t('labels.field')"
      :hint="t('labels.editorHint')"
      :error="listError"
    >
      <div
        v-if="rows.length"
        class="label-head"
        aria-hidden="true"
      >
        <span />
        <span>{{ t('labels.headColor') }}</span>
        <span
          v-for="locale in LABEL_LOCALES"
          :key="locale"
        >{{ t(`labels.languages.${locale}`) }}</span>
        <span>{{ t('labels.key') }} *</span>
        <span>{{ t('labels.category') }}</span>
        <span />
      </div>
      <ol class="label-rows">
        <li
          v-for="(row, index) in rows"
          :key="row.uid"
          class="label-row"
        >
          <span
            class="label-row-dot"
            :style="{ backgroundColor: `var(--wa-color-${row.color.toLowerCase()}-60)` }"
            aria-hidden="true"
          />
          <FormSelect
            v-model="row.color"
            :items="colorItems"
            :label="t('labels.color')"
            hide-label
            class="label-row-color"
          />
          <FormInput
            v-for="locale in LABEL_LOCALES"
            :key="locale"
            v-model="row.names[locale]"
            :label="t('labels.nameIn', { language: t(`labels.languages.${locale}`) })"
            hide-label
            :placeholder="t('labels.nameIn', { language: t(`labels.languages.${locale}`) })"
            maxlength="40"
            :invalid="isInvalid(row, locale)"
            :class="`label-row-name label-row-name-${locale.toLowerCase()}`"
            :data-locale="locale"
            @blur="leave(row, locale)"
          />
          <span
            v-if="row.key"
            class="label-row-key label-row-key-fixed"
            :title="t('labels.keyFixed')"
          >
            <wa-icon
              name="lock"
              :label="t('labels.keyFixed')"
            ></wa-icon>
            {{ row.key }}
          </span>
          <FormInput
            v-else
            :model-value="shownKey(row, required)"
            :label="t('labels.key')"
            hide-label
            :placeholder="t('labels.key')"
            :maxlength="MAX_KEY_LENGTH"
            autocapitalize="off"
            autocorrect="off"
            spellcheck="false"
            :invalid="isInvalid(row, 'key')"
            class="label-row-key"
            @update:model-value="setKey(row, $event)"
            @blur="leave(row, 'key')"
          />
          <FormInput
            v-model="row.category"
            :label="t('labels.category')"
            hide-label
            :placeholder="t('labels.category')"
            maxlength="40"
            class="label-row-category"
          />
          <span class="label-row-tools">
            <wa-button
              appearance="plain"
              variant="neutral"
              size="s"
              :disabled="index === 0"
              @click="move(index, -1)"
            >
              <wa-icon
                name="arrow-up"
                :label="t('labels.moveUp', { name: label(row, index) })"
              ></wa-icon>
            </wa-button>
            <wa-button
              appearance="plain"
              variant="neutral"
              size="s"
              :disabled="index === rows.length - 1"
              @click="move(index, 1)"
            >
              <wa-icon
                name="arrow-down"
                :label="t('labels.moveDown', { name: label(row, index) })"
              ></wa-icon>
            </wa-button>
            <wa-button
              appearance="plain"
              variant="danger"
              size="s"
              @click="remove(index)"
            >
              <wa-icon
                name="trash"
                :label="t('labels.removeLabel', { name: label(row, index) })"
              ></wa-icon>
            </wa-button>
          </span>
        </li>
      </ol>
      <wa-button
        appearance="outlined"
        variant="neutral"
        size="s"
        :disabled="rows.length >= MAX_LABELS"
        @click="addRow"
      >
        <wa-icon
          slot="start"
          name="plus"
        ></wa-icon>
        {{ t('labels.addLabel') }}
      </wa-button>
      <span
        v-if="rows.length >= MAX_LABELS"
        class="wa-body-s wa-color-text-quiet"
      >{{ t('labels.maxReached', { max: MAX_LABELS }) }}</span>
    </FormField>
    <Teleport
      :to="problemsTo ?? 'body'"
      :disabled="!problemsTo"
    >
      <ul
        v-if="messages.length"
        class="label-problems"
        data-form-error
        role="alert"
      >
        <li
          v-for="(message, index) in messages"
          :key="index"
        >
          {{ message }}
        </li>
      </ul>
    </Teleport>
  </div>
</template>

<style scoped>
.label-row-key {
  font-family: var(--wa-font-family-code);
}

/* A key that exists is text with a lock, not a field: it never changes. All of it is readable. */
.label-row-key-fixed {
  display: flex;
  align-items: baseline;
  gap: var(--wa-space-2xs);
  min-inline-size: 0;
  color: var(--wa-color-text-quiet);
  overflow-wrap: anywhere;
}

.label-problems {
  margin: 0;
  padding: 0;
  font-size: var(--wa-font-size-s);
  list-style: none;
  /* Many messages on a small screen scroll here; the form above keeps its room. */
  max-block-size: 45dvh;
  overflow-y: auto;
}

.label-rows {
  display: flex;
  flex-direction: column;
  gap: var(--wa-space-s);
  inline-size: 100%;
  margin: 0 0 var(--wa-space-s);
  padding: 0;
  list-style: none;
}

.label-row {
  display: grid;
  margin: 0;
  grid-template-columns: 0.75rem 7.5rem repeat(2, minmax(6rem, 1fr)) minmax(9.5rem, 1.3fr) minmax(5.5rem, 0.8fr) 6.5rem;
  align-items: center;
  gap: var(--wa-space-xs);
}

.label-head {
  display: grid;
  inline-size: 100%;
  grid-template-columns: 0.75rem 7.5rem repeat(2, minmax(6rem, 1fr)) minmax(9.5rem, 1.3fr) minmax(5.5rem, 0.8fr) 6.5rem;
  gap: var(--wa-space-xs);
  margin-block-end: var(--wa-space-2xs);
  color: var(--wa-color-text-quiet);
  font-size: var(--wa-font-size-xs);
}

.label-row-dot {
  inline-size: 0.75rem;
  block-size: 0.75rem;
  border-radius: 50%;
}

.label-row-tools {
  display: flex;
}

@media (max-width: 48em) {
  .label-head {
    display: none;
  }

  .label-row {
    grid-template-columns: auto 1fr auto;
  }

  .label-row-name,
  .label-row-key,
  .label-row-category {
    grid-column: 2 / -1;
  }
}
</style>
