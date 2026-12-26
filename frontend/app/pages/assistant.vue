<script setup lang="ts">
import { useApolloClient, useMutation, useQuery } from '@vue/apollo-composable'
import type { ChatChoice, ChatMessage } from '~/components/assistant/Chat.vue'
import type { FormSelectItem } from '~/components/form/Select.vue'
import type { DraftPlanMutation, PlanTargetKind } from '~/graphql/generated/graphql'
import { manageableProjectsQuery } from '~/graphql/agents'
import { assistantIdeaQuery, draftPlanMutation } from '~/graphql/assistant'
import { projectSettingsQuery } from '~/graphql/settings'
import { sortByName } from '~/utils/project-filter'
import { createIdeaMutation } from '~/graphql/ideas'
import { importPlanMutation } from '~/graphql/planer'
import { classifyApolloError } from '~/utils/api'
import { countsText, ideaTitle, newCounts, planText, readPlan, targetForChoice, textDocument, withoutStruck } from '~/utils/assistant'
import { assistantStorageKey } from '~/utils/assistant-storage'

/**
 * AI assistant (assistant.use, docs/auftrag-m6.md §4): the person chats, by
 * text or voice; Claude asks with buttons where something is unclear and adds
 * to a project (or plans a new one). The preview shows what would be added;
 * new elements can be struck out. "Jetzt eintragen" saves, "In Ideen ablegen"
 * keeps the draft, nothing else is written.
 *
 * Project and target start on "Automatisch" (Auftrag 121 B1); an entry from a
 * project or an idea sets them and then leaves the address, so a reload keeps
 * the chat instead of starting anew (A-15).
 */

type Preview = NonNullable<DraftPlanMutation['draftPlan']['preview']>

const { t } = useI18n()
const toast = useToast()
const route = useRoute()
const router = useRouter()
const { resolveClient } = useApolloClient()
const { $apiErrors } = useNuxtApp()

useHead({ title: () => t('assistant.title') })

const { viewer } = useViewer()
const storageKey = assistantStorageKey(viewer.value?.id)

const messages = ref<ChatMessage[]>([])
const targetKind = ref<PlanTargetKind | null>(null)
const choices = ref<ChatChoice[]>([])
const plan = ref<string | null>(null)
const preview = ref<Preview | null>(null)
const hints = ref<string[]>([])
/** Labels the plan adds to the chosen project (Auftrag 129 C) */
const newLabels = ref<{ key: string, name: string, category?: string | null, color: string }[]>([])
const struck = ref<Set<string>>(new Set())
const projectId = ref<string | null>(null)
/** The server took the project from the first message (A-17): the field says so. */
const projectNamed = ref(false)
const templateId = ref<string | null>(null)
const ideaId = ref<string | null>(null)
const importError = ref<string | null>(null)

/** The projects the person may add to: the choices of the field "Projekt". */
const { result: projectsResult } = useQuery(manageableProjectsQuery, null, { fetchPolicy: 'cache-and-network' })
// Alphabetical, like the sidebar (Auftrag 121 B).
const projects = computed(() => sortByName((projectsResult.value?.projects ?? [])
  .filter(project => !project.archivedAt && project.viewerRights.includes('PLANER_IMPORT'))))
const projectItems = computed<FormSelectItem[]>(() => projects.value.map(project => ({ label: project.name, value: project.id })))
const projectName = computed(() => projects.value.find(project => project.id === projectId.value)?.name ?? null)

/** Name and avatar of the assignees in the preview (A-8): the members of the chosen project and the person themselves. */
const { result: membersResult } = useQuery(projectSettingsQuery, () => ({ id: projectId.value as string }), () => ({ enabled: projectId.value !== null }))
const people = computed(() => {
  const map = new Map<string, { name: string, avatarUrl: string | null, isAgent: boolean }>()

  for (const member of projectId.value ? membersResult.value?.project?.members ?? [] : []) {
    if (member.user.email) {
      map.set(member.user.email.toLowerCase(), { name: member.user.name, avatarUrl: member.user.avatarUrl ?? null, isAgent: member.user.isAgent === true })
    }
  }

  if (viewer.value?.email) {
    map.set(viewer.value.email.toLowerCase(), { name: viewer.value.name, avatarUrl: viewer.value.avatarUrl ?? null, isAgent: false })
  }

  return map
})

// A project the person may not add to (any more) is dropped; "Automatisch" again.
watch([projectsResult, projectId], ([value]) => {
  if (value && projectId.value && !projects.value.some(project => project.id === projectId.value)) {
    projectId.value = null
  }
})

const entryProject = typeof route.query.project === 'string' ? route.query.project : null
const entryIdea = typeof route.query.idea === 'string' ? route.query.idea : null

// The chat survives a reload of the page (this tab only). An entry from a project or an idea starts a new chat
// instead and then leaves the address; without a chat only a reload keeps project and target, so the menu starts on
// "Automatisch".
onMounted(() => {
  if (entryProject || entryIdea) {
    projectId.value = entryProject
    ideaId.value = entryIdea
    void router.replace({ query: { ...route.query, project: undefined, idea: undefined } })

    if (entryIdea) {
      void openIdea(entryIdea)
    }

    return
  }

  try {
    const saved = JSON.parse(sessionStorage.getItem(storageKey) ?? 'null') as Record<string, unknown> | null

    // Without a chat only a reload keeps the project and the target of the entry (Auftrag 121 C9); the menu starts anew.
    const reloaded = (performance.getEntriesByType('navigation')[0] as PerformanceNavigationTiming | undefined)?.type === 'reload'
    const keepsSelection = reloaded && (saved?.projectId || saved?.targetKind)

    if (saved && ((saved.messages as ChatMessage[] | undefined)?.length || saved.plan || keepsSelection)) {
      messages.value = (saved.messages as ChatMessage[] | undefined) ?? []
      plan.value = saved.plan as string | null
      projectId.value = saved.projectId as string | null
      projectNamed.value = saved.projectNamed === true
      ideaId.value = (saved.ideaId as string | null) ?? null
      templateId.value = saved.templateId as string | null
      hints.value = (saved.hints as string[]) ?? []
      newLabels.value = (saved.newLabels as typeof newLabels.value | undefined) ?? []
      preview.value = (saved.preview as Preview | null) ?? null
      choices.value = (saved.choices as ChatChoice[]) ?? []
      targetKind.value = ['MILESTONE', 'TODO', 'TASK', 'IDEA'].includes(saved.targetKind as string) ? saved.targetKind as PlanTargetKind : null
    }
  } catch {
    // No storage (private mode) or an old format: start empty.
  }
})

watch([messages, targetKind, plan, projectId, projectNamed, ideaId, templateId, hints, newLabels, preview, choices], () => {
  try {
    sessionStorage.setItem(storageKey, JSON.stringify({
      messages: messages.value,
      targetKind: targetKind.value,
      plan: plan.value,
      projectId: projectId.value,
      projectNamed: projectNamed.value,
      ideaId: ideaId.value,
      templateId: templateId.value,
      hints: hints.value,
      newLabels: newLabels.value,
      preview: preview.value,
      choices: choices.value
    }))
  } catch {
    // Storage is a convenience only.
  }
}, { deep: true })

const silent = { context: { silentErrors: true } }
const { mutate: draft, loading: drafting } = useMutation(draftPlanMutation, silent)
const { mutate: importPlan, loading: importing } = useMutation(importPlanMutation, {
  ...silent,
  refetchQueries: ['SidebarProjects']
})
const { mutate: createIdea, loading: savingIdea } = useMutation(createIdeaMutation, silent)
const checking = ref(false)

/**
 * Message of a failed request. Login and the like are still handled by
 * the app (redirects), the message stays in the chat or the preview.
 */
function failure(error: unknown): string {
  const apiError = classifyApolloError(error)

  if (apiError.kind !== 'validation' && apiError.kind !== 'unknown') {
    $apiErrors.trigger(apiError)
  }

  return Object.values(apiError.fields)[0]?.[0] ?? apiError.message ?? t('apiError.unknown')
}

/** The plan without what the person struck out. */
function currentPlanText(): string | null {
  const document = readPlan(plan.value)

  return document ? planText(withoutStruck(document, struck.value)) : null
}

async function send(text: string, note?: string) {
  messages.value.push({ role: 'USER', content: text, note })
  choices.value = []

  try {
    const response = await draft({
      messages: messages.value.filter(message => !message.failed && !message.local).map(({ role, content, note }) => ({ role, content: note ? `${content} (${note})` : content })),
      projectId: projectId.value,
      templateId: templateId.value,
      targetKind: targetKind.value,
      currentPlan: currentPlanText(),
      ideaId: ideaId.value
    })
    const answer = response?.data?.draftPlan

    if (answer) {
      // On "Automatisch" the server may take the project named in the message (A-17).
      if (!projectId.value && answer.projectId) {
        projectId.value = answer.projectId
        projectNamed.value = true
      }

      messages.value.push({ role: 'ASSISTANT', content: answer.reply || t('assistant.chat.planReady') })
      choices.value = answer.choices.map(choice => ({ ...choice }))
      hints.value = [...answer.hints]
      newLabels.value = (answer.newLabels ?? []).map(label => ({ ...label }))
      // The server says which template the plan is on (a button or named in the text); it goes with the import.
      templateId.value = projectId.value ? null : answer.templateId ?? null

      if (answer.plan) {
        plan.value = answer.plan
        preview.value = answer.preview ?? null
        struck.value = new Set()
        importError.value = null
      }

      // The target "Idee" plans nothing into a project: the draft goes straight to the idea dialog.
      if (targetKind.value === 'IDEA') {
        toIdeas()
      }
    }
  } catch (error) {
    messages.value.push({ role: 'ASSISTANT', content: failure(error), failed: true })
  }
}

/** A button: it fixes project or template where it says so, and goes on as a message. */
function choose(choice: ChatChoice) {
  if (choice.kind === 'IDEA') {
    toIdeas()

    return
  }

  if (choice.kind === 'PROJECT') {
    projectId.value = choice.value ?? null
  } else if (choice.kind === 'NEW_PROJECT') {
    projectId.value = null
  } else if (choice.kind === 'TEMPLATE') {
    templateId.value = choice.value ?? null
  } else if (choice.kind === 'NO_TEMPLATE') {
    templateId.value = null
  }

  // The button the person pressed wins over the selected target kind (A-13): the selection follows it.
  targetKind.value = targetForChoice(choice.kind, targetKind.value)

  const text = choice.kind === 'SHOW_ALL'
    ? t('assistant.chat.showAll')
    : t('assistant.chat.chose', { label: choice.label })

  // The id goes with the message for Claude, but the person does not see it.
  void send(text, choice.value && ['MILESTONE', 'APPEND_TO_TODO'].includes(choice.kind) ? choice.value : undefined)
}

/** Striking out an element checks the rest again (dry run). */
async function toggle(id: string) {
  const next = new Set(struck.value)

  if (next.has(id)) {
    next.delete(id)
  } else {
    next.add(id)
  }

  struck.value = next
  checking.value = true

  try {
    const text = currentPlanText()
    const response = text
      ? await importPlan({ projectId: projectId.value, document: text, mode: 'PARTIAL', dryRun: true, appendOnly: true, templateId: projectId.value ? null : templateId.value })
      : null

    if (response?.data?.importPlan) {
      preview.value = response.data.importPlan
    }
  } catch (error) {
    importError.value = failure(error)
  } finally {
    checking.value = false
  }
}

/**
 * "Mit dem Assistenten planen" at an idea (C5a): a saved draft goes straight into the preview, checked against the
 * project as it is now, without asking Claude again. Where the project has changed since, the chat says what. An idea
 * without a draft is planned by the assistant.
 */
async function openIdea(id: string) {
  let draft: string | null = null

  try {
    const { data } = await resolveClient().query({ query: assistantIdeaQuery, variables: { id }, fetchPolicy: 'network-only', context: { silentErrors: true } })

    draft = data?.idea?.draft ?? null
    projectId.value = data?.idea?.project?.id ?? projectId.value
  } catch {
    // Not readable: the assistant plans it, and the server says what is wrong.
  }

  if (!draft) {
    void send(t('assistant.chat.planIdea'))

    return
  }

  plan.value = draft
  checking.value = true

  try {
    const response = await importPlan({ projectId: projectId.value, document: draft, mode: 'PARTIAL', dryRun: true, appendOnly: true, ideaId: id })
    const result = response?.data?.importPlan ?? null

    preview.value = result
    const problems = (result?.errors ?? []).map(item => item.message)

    messages.value.push({
      role: 'ASSISTANT',
      content: problems.length ? t('assistant.chat.ideaDraftChanged', { list: problems.join(' ') }) : t('assistant.chat.ideaDraft'),
      local: true
    })
  } catch (error) {
    importError.value = failure(error)
  } finally {
    checking.value = false
  }
}

async function save(notifyAssignees: boolean) {
  const text = currentPlanText()

  if (!text) {
    return
  }

  importError.value = null
  const counts = newCounts(readPlan(text)!)

  try {
    const response = await importPlan({
      projectId: projectId.value,
      document: text,
      mode: 'PARTIAL',
      dryRun: false,
      appendOnly: true,
      notifyAssignees,
      templateId: projectId.value ? null : templateId.value,
      ideaId: ideaId.value
    })
    const result = response?.data?.importPlan

    if (result?.ok && result.projectId) {
      const added = countsText(counts, (kind, count) => t(`assistant.counts.${kind}`, { count }, count))

      toast.add({
        title: added ? t('assistant.imported', { list: added }) : t('assistant.importedNothing'),
        description: result.warnings.length ? t('planer.import.warningsDone', result.warnings.length) : undefined,
        color: result.warnings.length ? 'warning' : 'success'
      })
      reset()
      await navigateTo(`/projects/${result.projectId}`)
    } else if (result) {
      preview.value = result
    }
  } catch (error) {
    importError.value = failure(error)
  }
}

/** "In Ideen ablegen" opens the idea dialog with a suggestion (docs/fix-m6.md F9.5); saving keeps the draft. */
const ideaOpen = ref(false)
const ideaTitleText = ref('')
const ideaDescription = ref<Record<string, unknown> | null>(null)
const ideaProjectId = ref<string | null>(null)
const ideaShared = ref(false)
const ideaErrors = ref<Record<string, string>>({})

/** The focus goes to the title when the dialog has opened (Web Awesome would leave it on the dialog; 121 D6). */
function focusTitle(event: Event) {
  if (event.target === event.currentTarget) {
    (event.currentTarget as HTMLElement).querySelector<HTMLElement>('[data-idea-title]')?.focus()
  }
}

function toIdeas() {
  const firstUser = messages.value.find(message => message.role === 'USER')?.content ?? ''

  ideaTitleText.value = ideaTitle(readPlan(plan.value), projectId.value === null, firstUser)
  ideaDescription.value = textDocument(firstUser)
  ideaProjectId.value = projectId.value
  ideaShared.value = false
  ideaErrors.value = {}
  importError.value = null
  ideaOpen.value = true
}

async function saveIdea() {
  ideaErrors.value = {}

  try {
    await createIdea({ input: { title: ideaTitleText.value.trim(), description: ideaDescription.value, projectId: ideaProjectId.value, visibleToProject: ideaProjectId.value ? ideaShared.value : false, draft: currentPlanText() } })
    ideaOpen.value = false
    toast.add({ title: t('assistant.ideaSaved'), color: 'success' })
    reset()
    await navigateTo('/ideas')
  } catch (error) {
    const apiError = classifyApolloError(error)

    ideaErrors.value = Object.fromEntries(Object.entries(apiError.fields).map(([field, messages]) => [field.replace(/^input\./, ''), messages.join(' ')]))

    if (Object.keys(ideaErrors.value).length === 0) {
      ideaErrors.value = { title: failure(error) }
    }
  }
}

/** "Neu beginnen", "Verwerfen" and saving empty the chat; project and target go back to "Automatisch" (A-18). */
function reset() {
  messages.value = []
  choices.value = []
  plan.value = null
  preview.value = null
  hints.value = []
  newLabels.value = []
  struck.value = new Set()
  importError.value = null
  templateId.value = null
  projectId.value = null
  projectNamed.value = false
  targetKind.value = null
  ideaId.value = null
}

/** Side by side from "lg", stacked on small screens. */
const wide = ref(true)

onMounted(() => {
  const query = window.matchMedia('(min-width: 1024px)')
  const update = () => {
    wide.value = query.matches
  }

  update()
  query.addEventListener('change', update)
  onBeforeUnmount(() => query.removeEventListener('change', update))
})

/**
 * Share of the chat in percent while a draft is shown, remembered in the
 * browser. Without a draft the preview is a narrow strip (the chat gets
 * almost everything); the first draft opens it.
 */
const SPLIT_KEY = 'assistant-splitter'
const COLLAPSED_POSITION = 95

function savedPosition(): number {
  try {
    const value = Number(localStorage.getItem(SPLIT_KEY))

    return value >= 20 && value <= 80 ? value : 40
  } catch {
    return 40
  }
}

const chatShare = ref(40)
const collapsed = computed(() => plan.value === null)
const position = computed(() => (collapsed.value ? COLLAPSED_POSITION : chatShare.value))

onMounted(() => {
  chatShare.value = savedPosition()
})

function onReposition(event: Event): void {
  const value = (event.target as HTMLElement & { position: number }).position

  if (!collapsed.value && value >= 20 && value <= 80) {
    chatShare.value = value

    try {
      localStorage.setItem(SPLIT_KEY, String(Math.round(value)))
    } catch {
      // Storage is a convenience only.
    }
  }
}

/** New key per draft, so its appearance is animated again. */
const planVersion = ref(0)

watch(plan, (current, previous) => {
  if (current && current !== previous) {
    planVersion.value++
  }
})
</script>

<template>
  <PageFrame
    :title="t('assistant.title')"
    :breadcrumbs="[{ label: t('nav.workspace'), to: '/' }, { label: t('assistant.title') }]"
    fill
  >
    <wa-split-panel
      class="assistant-split"
      :orientation="wide ? 'horizontal' : 'vertical'"
      :position="position"
      @wa-reposition="onReposition"
    >
      <section
        slot="start"
        class="assistant-pane"
        :aria-label="t('assistant.chat.title')"
      >
        <AssistantChat
          :messages="messages"
          :choices="choices"
          :pending="drafting"
          :target-kind="targetKind"
          :target-kind-locked="messages.length > 0"
          :project-id="projectId"
          :projects="projectItems"
          :project-named="projectNamed"
          @send="send"
          @choose="choose"
          @update:target-kind="targetKind = $event"
          @update:project-id="projectId = $event"
          @reset="reset"
        />
      </section>

      <section
        slot="end"
        class="assistant-pane"
        :aria-label="t('assistant.preview.title')"
      >
        <!-- Collapsed: a narrow strip until the first draft -->
        <div
          v-if="collapsed"
          class="assistant-strip"
          :data-wide="wide ? '' : undefined"
        >
          <wa-icon name="timeline"></wa-icon>
          <span class="assistant-strip-title">{{ t('assistant.preview.title') }}</span>
        </div>

        <div
          v-else
          class="assistant-preview"
        >
          <AssistantPlanPreview
            :key="planVersion"
            :plan="plan!"
            :preview="preview"
            :hints="hints"
            :new-labels="newLabels"
            :struck="struck"
            :existing-project="projectId !== null"
            :people="people"
            :busy="importing || savingIdea"
            :checking="checking"
            :error="importError"
            @toggle="toggle"
            @import="save"
            @ideas="toIdeas"
            @discard="reset"
          />
        </div>
      </section>
    </wa-split-panel>

    <AppDialog
      v-model:open="ideaOpen"
      :label="t('ideas.new')"
      @wa-after-show="focusTitle"
    >
      <form
        class="wa-stack wa-gap-m"
        @submit.prevent="saveIdea"
      >
        <FormInput
          v-model="ideaTitleText"
          data-idea-title
          :label="t('ideas.fieldTitle')"
          :error="ideaErrors.title"
          required
        />
        <div class="wa-stack wa-gap-2xs">
          <span class="wa-caption-m">{{ t('ideas.fieldDescription') }}</span>
          <RichTextEditor v-model="ideaDescription" />
          <p
            v-if="ideaErrors.description"
            class="wa-caption-s"
            data-form-error
          >
            {{ ideaErrors.description }}
          </p>
        </div>
        <p
          v-if="projectName && ideaProjectId"
          class="wa-caption-s"
        >
          {{ t('assistant.ideaProject', { name: projectName }) }}
        </p>
        <FormSwitch
          v-if="ideaProjectId"
          v-model="ideaShared"
          :label="t('ideas.fieldShared')"
          :hint="ideaErrors.visibleToProject || t('ideas.fieldSharedHint')"
        />
      </form>
      <template #footer>
        <wa-button
          appearance="plain"
          variant="neutral"
          @click="ideaOpen = false"
        >
          {{ t('common.cancel') }}
        </wa-button>
        <wa-button
          variant="brand"
          :loading="savingIdea"
          :disabled="ideaTitleText.trim().length < 2"
          @click="saveIdea"
        >
          {{ t('common.save') }}
        </wa-button>
      </template>
    </AppDialog>
  </PageFrame>
</template>

<style scoped>
.assistant-split {
  block-size: 100%;
  --min: 20%;
  --max: 95%;
}

.assistant-pane {
  block-size: 100%;
  min-block-size: 0;
  min-inline-size: 0;
}

.assistant-strip {
  display: flex;
  align-items: center;
  justify-content: center;
  gap: var(--wa-space-xs);
  block-size: 100%;
  background-color: var(--wa-color-surface-raised);
  color: var(--wa-color-text-quiet);
}

.assistant-strip[data-wide] {
  flex-direction: column;
  border-inline-start: var(--wa-border-width-s) var(--wa-border-style) var(--wa-color-surface-border);
}

.assistant-strip:not([data-wide]) {
  border-block-start: var(--wa-border-width-s) var(--wa-border-style) var(--wa-color-surface-border);
}

.assistant-strip-title {
  font-size: var(--wa-font-size-xs);
  font-weight: var(--wa-font-weight-semibold);
  letter-spacing: 0.05em;
  text-transform: uppercase;
}

.assistant-strip[data-wide] .assistant-strip-title {
  writing-mode: vertical-rl;
}

.assistant-preview {
  block-size: 100%;
  overflow-y: auto;
  padding: var(--wa-space-l) var(--wa-space-l) 0;
}
</style>
