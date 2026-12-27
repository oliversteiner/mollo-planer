<script setup lang="ts">
import type { FormSelectItem } from '~/components/form/Select.vue'
import type { PlanTargetKind } from '~/graphql/generated/graphql'
/**
 * Chat with the AI assistant: messages, then three inputs below each other
 * (Auftrag 121 B1): the project, what to plan and the text with voice input.
 * Enter sends, Shift+Enter makes a new line. When an answer comes, the focus
 * goes to its first button (or back to the text field), so the next step is
 * one key away (G3).
 */
export interface ChatMessage {
  role: 'USER' | 'ASSISTANT'
  content: string
  /** Shown in red; not sent to Claude again */
  failed?: boolean
  /** Written by the app, not by Claude (the saved draft of an idea); not sent to Claude */
  local?: boolean
  /** Goes to Claude with the message (an id), not shown */
  note?: string
}

export interface ChatChoice {
  kind: string
  label: string
  detail?: string | null
  value?: string | null
  recommended: boolean
}

const props = defineProps<{
  messages: ChatMessage[]
  pending?: boolean
  /** The project the chat adds to; null is "Automatisch" */
  projectId?: string | null
  /** Projects the person may add to */
  projects?: readonly FormSelectItem[]
  /** The server took the project from the first message */
  projectNamed?: boolean
  /** Buttons of the last answer (docs/auftrag-m6.md §4.1) */
  choices?: readonly ChatChoice[]
  targetKind?: PlanTargetKind | null
  targetKindLocked?: boolean
}>()

const emit = defineEmits<{
  'send': [text: string]
  'reset': []
  'choose': [choice: ChatChoice]
  'update:targetKind': [targetKind: PlanTargetKind | null]
  'update:projectId': [projectId: string | null]
}>()

const { t, localeProperties } = useI18n()

const targetKindItems = computed(() => [
  { label: t('assistant.chat.targetAutomatic'), value: '' },
  { label: t('assistant.chat.targetMilestone'), value: 'MILESTONE' },
  { label: t('assistant.chat.targetTodo'), value: 'TODO' },
  { label: t('assistant.chat.targetTask'), value: 'TASK' },
  { label: t('assistant.chat.targetIdea'), value: 'IDEA' }
])

const projectItems = computed<FormSelectItem[]>(() => [
  { label: t('assistant.chat.projectAutomatic'), value: '' },
  ...(props.projects ?? [])
])

const projectHint = computed(() => {
  const hint = props.projectNamed && props.projectId
    ? t('assistant.chat.projectNamed')
    : props.projectId ? t('assistant.chat.projectHint') : t('assistant.chat.projectHintAutomatic')

  return props.targetKindLocked ? `${hint} ${t('assistant.chat.locked')}` : hint
})

/** The hint says what the current choice does (A-11). */
const targetHint = computed(() => {
  const hint = t(`assistant.chat.targetHints.${props.targetKind ?? 'AUTOMATIC'}`)

  return props.targetKindLocked ? `${hint} ${t('assistant.chat.locked')}` : hint
})

const input = ref('')
const list = ref<HTMLElement | null>(null)
const choiceGroup = ref<HTMLElement | null>(null)
const form = ref<HTMLElement | null>(null)
const voiceHintSeen = ref(false)
const voiceId = useId()

const speech = useSpeechInput(
  () => localeProperties.value.language ?? 'de-CH',
  (text) => {
    input.value = input.value.trim() ? `${input.value.trim()} ${text}` : text
  }
)

const voiceHint = computed(() => speech.provider.value
  ? t('assistant.chat.voiceHint', { provider: speech.provider.value })
  : t('assistant.chat.voiceHintGeneric'))

// The hint shows in the open until the first recording (A-19); the tooltip stays.
watch(() => speech.listening.value, (listening) => {
  voiceHintSeen.value = voiceHintSeen.value || listening
})

/** Text field plus what is being recognized right now. */
const shown = computed({
  get: () => (speech.interim.value ? `${input.value} ${speech.interim.value}`.trim() : input.value),
  set: (value: string) => {
    input.value = value
  }
})

function send() {
  const text = input.value.trim()

  if (!text || props.pending) {
    return
  }

  speech.stop()
  emit('send', text)
  input.value = ''
}

function onKeydown(event: KeyboardEvent) {
  if (event.key === 'Enter' && !event.shiftKey && !event.isComposing) {
    event.preventDefault()
    send()
  }
}

watch(() => [props.messages.length, props.pending], async () => {
  await nextTick()
  list.value?.scrollTo({ top: list.value.scrollHeight, behavior: 'smooth' })
})

// An answer has come: the focus goes to its first button, else back to the text field. The buttons can come a moment
// after the end of the loading, so they move the focus too, until the next message is sent.
let answered = false

async function focusAnswer(): Promise<void> {
  await nextTick()
  const button = choiceGroup.value?.querySelector('wa-button') ?? null
  const target = (button ?? form.value?.querySelector('wa-textarea')) as (HTMLElement & { updateComplete?: Promise<unknown> }) | null

  // A web component can take the focus only once it has drawn itself.
  await target?.updateComplete
  // Without scrolling: the log scrolls to the end by itself, so all buttons of the answer stay in view.
  target?.focus({ preventScroll: true })
}

watch(() => props.pending, (pending, before) => {
  answered = !pending && before === true

  if (answered) {
    void focusAnswer()
  }
})

watch(() => props.choices, () => {
  if (answered && !props.pending) {
    void focusAnswer()
  }
})
</script>

<template>
  <div class="chat">
    <div
      ref="list"
      class="chat-log"
      :data-empty="messages.length ? undefined : ''"
      role="log"
      aria-live="polite"
      :aria-label="t('assistant.chat.log')"
    >
      <div class="chat-column wa-stack wa-gap-m">
        <EmptyState
          v-if="!messages.length"
          icon="message-bot"
          :title="t('assistant.chat.emptyTitle')"
          :description="t('assistant.chat.emptyDescription')"
          bare
        />

        <div
          v-for="(message, index) in messages"
          :key="index"
          class="chat-message"
          :data-user="message.role === 'USER' ? '' : undefined"
        >
          <wa-avatar
            :label="message.role === 'USER' ? t('assistant.chat.you') : t('assistant.chat.assistant')"
            style="--size: 2rem"
          >
            <wa-icon
              slot="icon"
              :name="message.role === 'USER' ? 'user' : 'robot'"
            ></wa-icon>
          </wa-avatar>
          <div
            class="chat-bubble"
            :data-failed="message.failed ? '' : undefined"
          >
            <span class="wa-visually-hidden">{{ message.role === 'USER' ? t('assistant.chat.you') : t('assistant.chat.assistant') }}:</span>
            {{ message.content }}
          </div>
        </div>

        <div
          v-if="choices?.length && !pending"
          ref="choiceGroup"
          class="chat-choices"
          role="group"
          :aria-label="t('assistant.chat.choices')"
        >
          <wa-button
            v-for="(choice, index) in choices"
            :key="`${choice.kind}-${choice.value ?? index}`"
            :variant="choice.recommended ? 'brand' : 'neutral'"
            :appearance="choice.recommended ? 'filled' : 'outlined'"
            @click="emit('choose', choice)"
          >
            <span class="chat-choice">
              <span>{{ choice.label }}<span v-if="choice.recommended"> · {{ t('assistant.chat.recommended') }}</span></span>
              <small v-if="choice.detail">{{ choice.detail }}</small>
            </span>
          </wa-button>
        </div>

        <div
          v-if="pending"
          class="chat-thinking"
        >
          <wa-avatar
            :label="t('assistant.chat.assistant')"
            style="--size: 2rem"
          >
            <wa-icon
              slot="icon"
              name="robot"
            ></wa-icon>
          </wa-avatar>
          <wa-spinner></wa-spinner>
          <span>{{ t('assistant.chat.thinking') }}</span>
        </div>
      </div>
    </div>

    <div class="chat-input">
      <form
        ref="form"
        class="chat-column wa-stack wa-gap-xs"
        @submit.prevent="send"
      >
        <div class="chat-targets">
          <FormSelect
            :model-value="projectId ?? ''"
            :items="projectItems"
            :searchable="projectItems.length > 8"
            :label="t('assistant.chat.project')"
            :hint="projectHint"
            :disabled="targetKindLocked || pending"
            data-testid="assistant-project"
            @update:model-value="emit('update:projectId', $event ? String($event) : null)"
          />
          <FormSelect
            :model-value="targetKind ?? ''"
            :items="targetKindItems"
            :label="t('assistant.chat.targetKind')"
            :hint="targetHint"
            :disabled="targetKindLocked || pending"
            data-testid="assistant-target"
            @update:model-value="emit('update:targetKind', $event ? $event as PlanTargetKind : null)"
          />
        </div>
        <FormTextarea
          v-model="shown"
          :placeholder="speech.listening.value ? t('assistant.chat.listening') : t('assistant.chat.placeholder')"
          :label="t('assistant.chat.placeholder')"
          hide-label
          :rows="2"
          resize="auto"
          :disabled="pending"
          @keydown="onKeydown"
        />
        <div class="wa-split wa-gap-s">
          <div class="wa-cluster wa-gap-3xs">
            <template v-if="speech.supported.value">
              <wa-button
                :id="voiceId"
                :appearance="speech.listening.value ? 'filled' : 'plain'"
                :variant="speech.listening.value ? 'danger' : 'neutral'"
                :aria-pressed="speech.listening.value"
                :disabled="pending"
                @click="speech.toggle()"
              >
                <wa-icon
                  :name="speech.listening.value ? 'microphone-slash' : 'microphone'"
                  :label="speech.listening.value ? t('assistant.chat.voiceStop') : t('assistant.chat.voiceStart')"
                ></wa-icon>
              </wa-button>
              <wa-tooltip :for="voiceId">
                {{ voiceHint }}
              </wa-tooltip>
            </template>
            <wa-button
              v-if="messages.length"
              appearance="plain"
              variant="neutral"
              :disabled="pending"
              @click="emit('reset')"
            >
              <wa-icon
                slot="start"
                name="arrow-rotate-left"
              ></wa-icon>
              {{ t('assistant.chat.reset') }}
            </wa-button>
          </div>
          <wa-button
            type="submit"
            variant="brand"
            :disabled="!input.trim()"
            :loading="pending"
          >
            <wa-icon
              slot="start"
              name="paper-plane-top"
            ></wa-icon>
            {{ t('assistant.chat.send') }}
          </wa-button>
        </div>
        <p
          v-if="speech.supported.value && !voiceHintSeen"
          class="wa-caption-s chat-voice-hint"
        >
          {{ voiceHint }}
        </p>
        <p
          v-if="speech.error.value"
          class="wa-caption-s"
          data-form-error
        >
          {{ t('assistant.chat.voiceError', { error: speech.error.value }) }}
        </p>
      </form>
    </div>
  </div>
</template>

<style scoped>
.chat {
  display: flex;
  flex-direction: column;
  block-size: 100%;
  min-block-size: 0;
}

.chat-log {
  display: flex;
  flex: 1;
  flex-direction: column;
  min-block-size: 0;
  padding: var(--wa-space-l);
  overflow-y: auto;
}

.chat-log:focus-visible {
  outline: var(--wa-focus-ring);
  outline-offset: calc(-1 * var(--wa-focus-ring-width));
}

/* Without messages the introduction sits in the middle of the free space, not at the top. */
.chat-log[data-empty] > .chat-column {
  margin-block: auto;
}

.chat-column {
  inline-size: 100%;
  max-inline-size: 48rem;
  margin-inline: auto;
}

.chat-message {
  display: flex;
  gap: var(--wa-space-s);
}

.chat-message[data-user] {
  flex-direction: row-reverse;
}

.chat-bubble {
  max-inline-size: 85%;
  padding: var(--wa-space-xs) var(--wa-space-s);
  border-radius: var(--wa-border-radius-l);
  background-color: var(--wa-color-neutral-fill-quiet);
  font-size: var(--wa-font-size-s);
  white-space: pre-line;
}

.chat-message[data-user] .chat-bubble {
  background-color: var(--wa-color-brand-fill-quiet);
}

.chat-bubble[data-failed] {
  background-color: var(--wa-color-danger-fill-quiet);
  color: var(--wa-color-danger-on-quiet);
}

.chat-choices {
  display: flex;
  flex-wrap: wrap;
  gap: var(--wa-space-s);
  padding-inline-start: calc(2rem + var(--wa-space-s));
}

.chat-choice {
  display: flex;
  flex-direction: column;
  align-items: flex-start;
  white-space: normal;
  text-align: start;
}

.chat-choice small {
  color: var(--wa-color-text-quiet);
}

.chat-thinking {
  display: flex;
  align-items: center;
  gap: var(--wa-space-s);
  color: var(--wa-color-text-quiet);
  font-size: var(--wa-font-size-s);
}

/* Project and target below each other (decision Oliver 17.12.), close together so the inputs stay low (G4). */
.chat-targets {
  display: flex;
  flex-direction: column;
  gap: var(--wa-space-xs);
}

.chat-voice-hint {
  margin: 0;
  color: var(--wa-color-text-quiet);
}

/* Narrow or low screens: the introduction under the empty chat gives way, the inputs keep the room (A-9, 390 wide). */
@media (max-width: 30rem), (max-height: 44rem) {
  .chat-log :deep(.empty-state-description) {
    display: none;
  }

  .chat-log :deep(.empty-state) {
    padding: var(--wa-space-s);
  }
}

.chat-input {
  padding: var(--wa-space-m);
  border-block-start: var(--wa-border-width-s) var(--wa-border-style) var(--wa-color-surface-border);
}
</style>
