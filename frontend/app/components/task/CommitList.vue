<script setup lang="ts">
/**
 * The commits of a task (Auftrag 48): the field to add one on top (in the row of the status), below it the list, one
 * commit per line: short hash (the full one as title), a button that opens it on GitHub (only with a repository; the
 * hash itself is no link) and a button to remove it. Removing asks in the same line (R11, no dialog over the dialog).
 * «Ohne Commit» stands in the list in the same form. Without the right to edit the task, only the list.
 */
const props = defineProps<{
  commits: readonly string[]
  withoutCommit: boolean
  editable: boolean
  /** none is allowed only for done tasks (the field offers «Ohne Commit» only then). */
  canNone: boolean
  error?: string
  /** `owner/name` of the project's repository on GitHub; without it there is no link button. */
  repository?: string | null
}>()

const emit = defineEmits<{
  add: [value: string]
  remove: [sha: string]
}>()

const { t } = useI18n()

/** What is typed stays until the list took it, so a refused hash can be corrected. */
const draft = ref('')
/** A message of the list itself (the hash is there already); the server stays silent about that. */
const localError = ref('')
/** The entry (a hash or `none`) that asks «Commit entfernen?» in its line. */
const confirming = ref<string | null>(null)
const rows = ref<HTMLElement | null>(null)

watch([() => props.commits.length, () => props.withoutCommit], () => {
  draft.value = ''
})

watch(draft, () => {
  localError.value = ''
})

/** The same commit: equal, or one is the start of the other (git shortens hashes). */
function sameCommit(a: string, b: string): boolean {
  return a === b || a.startsWith(b) || b.startsWith(a)
}

function add(value: string): void {
  const entry = value.trim()
  if (entry === '') return

  if (entry.toLowerCase() !== 'none' && props.commits.some(sha => sameCommit(sha, entry.toLowerCase()))) {
    localError.value = t('task.commit.duplicate')
    return
  }

  emit('add', entry)
}

function commitUrl(sha: string): string {
  return `https://github.com/${props.repository}/commit/${sha}`
}

/** Focus a button of the list once it is rendered; a button that is not there (or not ready) is no error. */
async function focusButton(selector: string): Promise<void> {
  await nextTick()
  const button = rows.value?.querySelector<HTMLElement & { updateComplete?: Promise<unknown> }>(selector)

  try {
    await button?.updateComplete
    button?.focus()
  } catch {
    // The focus is a convenience, not part of the action.
  }
}

async function ask(entry: string): Promise<void> {
  confirming.value = entry
  await focusButton('[data-confirm-yes]')
}

async function cancel(entry: string): Promise<void> {
  confirming.value = null
  await focusButton(`[data-remove="${entry}"]`)
}

/** Escape in the question only cancels the question: the drawer around it must stay open (its own Escape is the default action). */
function onEscape(entry: string, event: KeyboardEvent): void {
  if (confirming.value !== entry) return

  event.preventDefault()
  event.stopPropagation()
  void cancel(entry)
}

function confirm(entry: string): void {
  confirming.value = null
  emit('remove', entry)
}
</script>

<template>
  <div
    class="commit-list wa-stack"
    data-help="task.commit-add"
  >
    <TaskCommitField
      v-if="editable"
      v-model="draft"
      :label="t('task.commit.add')"
      :hint="canNone ? t('task.commit.addHintDone') : t('task.commit.addHint')"
      :can-none="canNone && !withoutCommit && commits.length === 0"
      :error="localError || error"
      @change="add"
    />
    <ul
      v-if="commits.length || withoutCommit"
      ref="rows"
      class="commit-items wa-list-plain"
      :aria-label="t('task.commit.listLabel')"
    >
      <li
        v-for="entry in [...(withoutCommit ? ['none'] : []), ...commits]"
        :key="entry"
        class="commit-item"
        @keydown.escape="onEscape(entry, $event)"
      >
        <template v-if="confirming === entry">
          <span class="commit-question">{{ t('task.commit.confirmRemove') }}</span>
          <wa-button
            size="s"
            variant="danger"
            appearance="outlined"
            data-confirm-yes
            @click="confirm(entry)"
          >
            {{ t('task.commit.confirmYes') }}
          </wa-button>
          <wa-button
            size="s"
            appearance="plain"
            variant="neutral"
            @click="cancel(entry)"
          >
            {{ t('common.cancel') }}
          </wa-button>
        </template>
        <template v-else>
          <span
            v-if="entry === 'none'"
            class="commit-text"
          >{{ t('task.commit.none') }}</span>
          <code
            v-else
            class="commit-text"
            :title="entry"
          >{{ entry.slice(0, 7) }}</code>
          <wa-button
            v-if="entry !== 'none' && repository"
            appearance="plain"
            variant="neutral"
            size="s"
            :href="commitUrl(entry)"
            target="_blank"
            rel="noopener noreferrer"
            :title="t('task.commit.openOnGithub')"
          >
            <wa-icon
              name="arrow-up-right-from-square"
              :label="t('task.commit.openOnGithubFor', { sha: entry.slice(0, 7) })"
            ></wa-icon>
          </wa-button>
          <wa-button
            v-if="editable"
            appearance="plain"
            variant="neutral"
            size="s"
            :data-remove="entry"
            :title="t('task.commit.removeTitle')"
            @click="ask(entry)"
          >
            <wa-icon
              name="xmark"
              :label="entry === 'none' ? t('task.commit.removeNone') : t('task.commit.remove', { sha: entry.slice(0, 7) })"
            ></wa-icon>
          </wa-button>
        </template>
      </li>
    </ul>
    <span
      v-else-if="!editable"
      class="wa-body-s"
    >{{ t('task.commit.empty') }}</span>
  </div>
</template>

<style scoped>
.commit-items {
  display: flex;
  flex-direction: column;
  gap: var(--wa-space-xs);
  margin: 0;
  padding: 0;
}

/* One commit per line. */
.commit-item {
  display: flex;
  align-items: center;
  gap: var(--wa-space-xs);
  min-height: 2rem;
}

.commit-text {
  flex: 1;
  padding: 0;
  background: none;
  font-family: var(--wa-font-family-code);
  font-size: var(--wa-font-size-s);
}

.commit-question {
  flex: 1;
  font-size: var(--wa-font-size-s);
}

.commit-item:has(.commit-question) {
  flex-wrap: wrap;
}

/* The question takes the line, the two buttons stand below it (the column is narrow, also in the details at 390 px). */
.commit-item:has(.commit-question) .commit-question {
  flex-basis: 100%;
  font-weight: var(--wa-font-weight-semibold);
}
</style>
