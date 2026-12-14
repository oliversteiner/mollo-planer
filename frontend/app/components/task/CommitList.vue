<script setup lang="ts">
/**
 * The commits of a task (Auftrag 48): a list of short hashes (the full one as title), each with a button to remove it,
 * and the field to add one. «Ohne Commit» stands alone in the list. Built like the labels of the task: small pills.
 * Without the right to edit the task, only the list.
 */
const props = defineProps<{
  commits: readonly string[]
  withoutCommit: boolean
  editable: boolean
  /** none is allowed only for done tasks (the field offers «Ohne Commit» only then). */
  canNone: boolean
  error?: string
}>()

const emit = defineEmits<{
  add: [value: string]
  remove: [sha: string]
}>()

const { t } = useI18n()

/** What is typed stays until the list took it, so a refused hash can be corrected. */
const draft = ref('')

watch(() => [props.commits.length, props.withoutCommit], () => {
  draft.value = ''
})

function add(value: string): void {
  const entry = value.trim()
  if (entry !== '') emit('add', entry)
}
</script>

<template>
  <FormField
    :label="t('task.commit.listLabel')"
    class="commit-list"
  >
    <ul
      v-if="commits.length || withoutCommit"
      class="commit-items wa-list-plain"
      :aria-label="t('task.commit.listLabel')"
    >
      <li
        v-if="withoutCommit"
        class="commit-item"
      >
        {{ t('task.commit.none') }}
        <wa-button
          v-if="editable"
          appearance="plain"
          variant="neutral"
          size="s"
          :aria-label="t('task.commit.removeNone')"
          @click="emit('remove', 'none')"
        >
          <wa-icon name="xmark"></wa-icon>
        </wa-button>
      </li>
      <li
        v-for="sha in commits"
        :key="sha"
        class="commit-item"
      >
        <code :title="sha">{{ sha.slice(0, 7) }}</code>
        <wa-button
          v-if="editable"
          appearance="plain"
          variant="neutral"
          size="s"
          :aria-label="t('task.commit.remove', { sha: sha.slice(0, 7) })"
          @click="emit('remove', sha)"
        >
          <wa-icon name="xmark"></wa-icon>
        </wa-button>
      </li>
    </ul>
    <span
      v-else-if="!editable"
      class="wa-body-s"
    >{{ t('task.commit.empty') }}</span>
    <TaskCommitField
      v-if="editable"
      v-model="draft"
      :label="t('task.commit.add')"
      :hint="canNone ? t('task.commit.addHintDone') : t('task.commit.addHint')"
      :can-none="canNone && !withoutCommit && commits.length === 0"
      :error="error"
      @change="add"
    />
  </FormField>
</template>

<style scoped>
.commit-items {
  display: flex;
  flex-wrap: wrap;
  gap: var(--wa-space-3xs);
  margin: 0;
  padding: 0;
}

/* Like a label of the task: a small neutral pill. */
.commit-item {
  display: inline-flex;
  align-items: center;
  gap: var(--wa-space-2xs);
  padding: 0.125em 0.125em 0.125em 0.5em;
  border: var(--wa-border-width-s) var(--wa-border-style) var(--wa-color-surface-border);
  border-radius: var(--wa-border-radius-pill);
  background-color: var(--wa-color-neutral-fill-quiet);
  color: var(--wa-color-text-normal);
  font-size: var(--wa-font-size-xs);
  line-height: 1.4;
  white-space: nowrap;
}

.commit-item code {
  padding: 0;
  background: none;
  font-family: var(--wa-font-family-code);
  font-size: inherit;
}

/* The remove button stays as small as the text, so the pill keeps the height of a label. */
.commit-item wa-button {
  --wa-form-control-height: 1.4em;
  font-size: inherit;
}

.commit-item wa-button::part(base) {
  height: auto;
  min-height: 0;
  padding: 0 0.25em;
}
</style>
