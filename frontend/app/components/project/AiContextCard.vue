<script setup lang="ts">
import { useMutation, useQuery } from '@vue/apollo-composable'
import {
  clearProjectAiContextMutation,
  projectAiContextQuery,
  removeProjectAiContextFileMutation,
  setProjectAiContextMutation,
  uploadProjectAiContextFileMutation
} from '~/graphql/aicontext'
import { formatDateTime } from '~/utils/dates'
import { AI_CONTEXT_LIMIT, contextCharacters, fileProblem } from '~/utils/ai-context'

/**
 * Project settings: background knowledge for the assistant (aiContext.update, docs/auftrag-m6.md §3):
 * a text and a .txt/.md file, together up to 20 000 characters, with a counter. "Share with tools"
 * lets external tools (MCP get_project_ai_context) read it. It is background knowledge, never
 * instructions; the assistant reads it as such.
 */
const props = defineProps<{ projectId: string }>()

const { t, n, localeProperties } = useI18n()
const toast = useToast()
const { errors, pending, run } = useGraphqlForm()

const { result } = useQuery(projectAiContextQuery, () => ({ id: props.projectId }), { fetchPolicy: 'cache-and-network' })
const saved = computed(() => result.value?.project?.aiContext ?? null)

const text = ref('')
const shared = ref(false)
const input = ref<HTMLInputElement | null>(null)
const textField = ref<{ $el: HTMLElement } | null>(null)
const fileError = ref('')
const fileSavedNote = ref(false)

/** "uploaded 17.12.2026, 07:58 · 167 characters" (D3c); without a date for files that came before it was kept. */
const fileInfo = computed(() => {
  const context = saved.value

  if (!context?.fileName) {
    return ''
  }

  const count = n((context.fileText ?? '').length)

  return context.fileUploadedAt
    ? t('aiContext.fileInfo', { date: formatDateTime(context.fileUploadedAt, localeProperties.value.language ?? 'de-CH'), count })
    : t('aiContext.fileInfoNoDate', { count })
})

/**
 * The form takes over the saved state only when it has nothing of its own: nothing typed (not dirty before the
 * change), or the text or the switch themselves changed on the server. Uploading, removing or undoing a file changes
 * only the file, so what was typed stays (121 E, Auflage).
 */
watch(saved, (context, previous) => {
  const savedText = context?.text ?? ''
  const savedShared = context?.sharedWithTools ?? false
  const previousText = previous?.text ?? ''
  const previousShared = previous?.sharedWithTools ?? false
  const wasDirty = text.value !== previousText || shared.value !== previousShared

  if (!previous || !wasDirty || savedText !== previousText || savedShared !== previousShared) {
    text.value = savedText
    shared.value = savedShared
  }
}, { immediate: true })

const used = computed(() => contextCharacters(text.value, saved.value?.fileText))
const over = computed(() => used.value > AI_CONTEXT_LIMIT)
const dirty = computed(() => text.value !== (saved.value?.text ?? '') || shared.value !== (saved.value?.sharedWithTools ?? false))

const { mutate: setContext } = useMutation(setProjectAiContextMutation)
const { mutate: uploadFile } = useMutation(uploadProjectAiContextFileMutation)
const { mutate: removeFile } = useMutation(removeProjectAiContextFileMutation)
const { mutate: clearContext } = useMutation(clearProjectAiContextMutation)

async function save(): Promise<void> {
  const response = await run(() => setContext({ projectId: props.projectId, input: { text: text.value, sharedWithTools: shared.value } }))

  if (response) {
    toast.add({ title: t('aiContext.saved'), color: 'success' })
    // The button goes with «saved»; the focus would be lost on the page otherwise.
    await nextTick()
    textField.value?.$el.focus()
  }
}

async function onFile(event: Event): Promise<void> {
  const file = (event.target as HTMLInputElement).files?.[0]
  ;(event.target as HTMLInputElement).value = ''
  fileError.value = ''
  fileSavedNote.value = false

  if (!file) {
    return
  }

  const problem = fileProblem(file)

  if (problem) {
    fileError.value = t(`aiContext.file.${problem}`)

    return
  }

  const response = await run(() => uploadFile({ projectId: props.projectId, file }))

  if (response) {
    fileSavedNote.value = true
  } else {
    fileError.value = errors.value.file ?? ''
  }
}

/** Removing is undone from the message, not asked first (D3d): the text of the file is still in the page. */
async function removeTheFile(): Promise<void> {
  const name = saved.value?.fileName
  const content = saved.value?.fileText ?? ''
  fileError.value = ''
  fileSavedNote.value = false

  if (!name || !await run(() => removeFile({ projectId: props.projectId }))) {
    return
  }

  toast.add({
    title: t('aiContext.fileRemoved', { name }),
    color: 'success',
    action: {
      label: t('aiContext.undo'),
      run: async () => {
        if (await run(() => uploadFile({ projectId: props.projectId, file: new File([content], name, { type: 'text/plain' }) }))) {
          toast.add({ title: t('aiContext.fileRestored', { name }), color: 'success' })
        }
      }
    }
  })
}

async function clearAll(): Promise<void> {
  const response = await run(() => clearContext({ projectId: props.projectId }))

  if (response) {
    text.value = ''
    shared.value = false
  }
}
</script>

<template>
  <wa-card>
    <div slot="header">
      <h2 class="wa-heading-m">
        {{ t('aiContext.title') }}
      </h2>
      <p
        class="wa-body-s wa-color-text-quiet"
        data-zen="hide"
      >
        {{ t('aiContext.intro') }}
      </p>
    </div>

    <form
      class="wa-stack wa-gap-m"
      @submit.prevent="save"
    >
      <FormTextarea
        ref="textField"
        v-model="text"
        :label="t('aiContext.text')"
        :hint="t('aiContext.textHint')"
        :error="errors.text"
        :rows="6"
      />

      <div class="wa-stack wa-gap-xs">
        <span class="wa-caption-m">{{ t('aiContext.fileLabel') }}</span>
        <p class="ai-counter">
          {{ t('aiContext.fileHint') }}
        </p>
        <div
          v-if="saved?.fileName"
          class="wa-stack wa-gap-2xs"
        >
          <div class="wa-split wa-gap-s">
            <span class="ai-file">
              <span><wa-icon name="file-lines"></wa-icon> {{ saved.fileName }}</span>
              <small class="ai-counter">{{ fileInfo }}</small>
            </span>
            <wa-button
              appearance="plain"
              variant="danger"
              size="small"
              @click="removeTheFile"
            >
              {{ t('aiContext.removeFile') }}
            </wa-button>
          </div>
          <wa-details :summary="t('aiContext.viewFile')">
            <pre class="ai-file-text">{{ saved.fileText }}</pre>
          </wa-details>
        </div>
        <div class="wa-cluster wa-gap-s">
          <wa-button
            appearance="outlined"
            variant="neutral"
            size="small"
            @click="fileError = ''; input?.click()"
          >
            <wa-icon
              slot="start"
              name="upload"
            ></wa-icon>
            {{ saved?.fileName ? t('aiContext.replaceFile') : t('aiContext.chooseFile') }}
          </wa-button>
          <input
            ref="input"
            type="file"
            accept=".txt,.md,text/plain,text/markdown"
            class="wa-visually-hidden"
            tabindex="-1"
            aria-hidden="true"
            @change="onFile"
          >
        </div>
        <p
          v-if="fileSavedNote && !fileError"
          class="wa-caption-s ai-saved"
          role="status"
        >
          <wa-icon name="circle-check"></wa-icon> {{ t('aiContext.fileSaved') }}
        </p>
        <p
          v-if="fileError"
          class="wa-caption-s"
          data-form-error
        >
          {{ fileError }}
        </p>
      </div>

      <p
        class="ai-counter"
        :data-over="over ? '' : undefined"
        aria-live="polite"
      >
        {{ t('aiContext.counter', { used: n(used), limit: n(AI_CONTEXT_LIMIT) }) }}
      </p>

      <FormSwitch
        v-model="shared"
        :label="t('aiContext.share')"
        :hint="t('aiContext.shareHint')"
      />

      <div class="wa-split wa-gap-s">
        <wa-button
          v-if="saved"
          appearance="plain"
          variant="danger"
          @click="clearAll"
        >
          {{ t('aiContext.clear') }}
        </wa-button>
        <wa-button
          v-if="dirty"
          type="submit"
          variant="brand"
          :loading="pending"
          :disabled="over"
        >
          {{ t('common.save') }}
        </wa-button>
      </div>
    </form>
  </wa-card>
</template>

<style scoped>
.ai-counter {
  margin: 0;
  color: var(--wa-color-text-quiet);
  font-size: var(--wa-font-size-s);
}

.ai-file {
  display: flex;
  flex-direction: column;
}

.ai-file-text {
  max-block-size: 16rem;
  margin: 0;
  overflow: auto;
  font-size: var(--wa-font-size-s);
  white-space: pre-wrap;
  overflow-wrap: anywhere;
}

.ai-saved {
  margin: 0;
  color: var(--wa-color-success-on-quiet);
}

.ai-counter[data-over] {
  color: var(--wa-color-danger-on-quiet);
  font-weight: var(--wa-font-weight-semibold);
}
</style>
