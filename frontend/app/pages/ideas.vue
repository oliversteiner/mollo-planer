<script setup lang="ts">
import { useApolloClient, useMutation, useQuery } from '@vue/apollo-composable'
import type { IdeasQuery } from '~/graphql/generated/graphql'
import { createIdeaMutation, deleteIdeaMutation, discardIdeaMutation, ideaCountsQuery, ideasQuery, setIdeaStatusMutation, updateIdeaMutation } from '~/graphql/ideas'
import type { ProposalToAdopt } from '~/components/idea/AdoptDialog.vue'
import { formatDateTime, formatRelative } from '~/utils/dates'
import { countsText, newCounts, readPlan } from '~/utils/assistant'

/**
 * Ideas (docs/auftrag-m6.md §6): private notes, optionally with the draft of
 * the assistant. Own ideas only (those with ideas.viewAny see all). An idea
 * can be planned with the assistant, discarded, reopened and deleted (trash,
 * with undo). Adopted ideas link to the todos that came from them.
 *
 * Proposals of agents (Auftrag 83/84, docs/ux-agenten.md 14): an idea with an addressee. The filter «Für mich» shows
 * the ones for the viewer, who adopts them (dialog with preview), adjusts them in the assistant or discards them with
 * an optional reason. The numbers of the filters come with the list in one request (UX rule 6).
 */
type Idea = IdeasQuery['ideas']['data'][number]
type Filter = 'FOR_ME' | 'ALL' | 'OPEN' | 'ADOPTED' | 'DISCARDED'

const { t, localeProperties } = useI18n()
const toast = useToast()
const route = useRoute()
const router = useRouter()
const { viewer } = useViewer()
const language = computed(() => localeProperties.value.language ?? 'de-CH')

useHead({ title: () => t('ideas.title') })

/** The filter in the address (for a link and for Back): ?filter=for-me. Without it «Für mich» when proposals wait, else «Offen». */
const filterKeys: Record<string, Filter> = { 'for-me': 'FOR_ME', 'all': 'ALL', 'open': 'OPEN', 'adopted': 'ADOPTED', 'discarded': 'DISCARDED' }
const filter = ref<Filter>(filterKeys[String(route.query.filter)] ?? ((viewer.value?.openProposalsForMe ?? 0) > 0 ? 'FOR_ME' : 'OPEN'))

function choose(value: Filter) {
  filter.value = value
  const key = Object.keys(filterKeys).find(name => filterKeys[name] === value)

  void router.replace({ query: { ...route.query, filter: key } })
}

// A link to ?filter=… on this page (dashboard, palette) changes the filter too.
watch(() => route.query.filter, (value) => {
  const next = filterKeys[String(value)]

  if (next) {
    filter.value = next
  }
})

/**
 * Ideas load in steps of ten: with all the fields of a proposal the API's limit on query complexity (500) allows about ten per request.
 * The first page is the live query (the mutations refetch it); further pages are fetched by page number and kept in `more`.
 */
const LIST_SIZE = 10
const { resolveClient } = useApolloClient()
const listVariables = (page: number | null = null) => ({
  status: filter.value === 'ALL' || filter.value === 'FOR_ME' ? null : filter.value,
  forMe: filter.value === 'FOR_ME',
  first: LIST_SIZE,
  page
})
const { result, loading } = useQuery(ideasQuery, () => listVariables(), { fetchPolicy: 'cache-and-network' })
const more = ref<Idea[]>([])
const pagesLoaded = ref(1)
const loadingMore = ref(false)
const ideas = computed<Idea[]>(() => {
  const first = result.value?.ideas.data ?? []
  const seen = new Set(first.map(idea => idea.id))
  return [...first, ...more.value.filter(idea => !seen.has(idea.id))]
})

/** Loads pages 2..pages again, so that the list stays whole after an adopt, a discard or a delete. */
async function loadPages(pages: number) {
  loadingMore.value = true
  try {
    const client = resolveClient()
    const loaded: Idea[] = []
    for (let page = 2; page <= pages; page++) {
      const { data } = await client.query({ query: ideasQuery, variables: listVariables(page), fetchPolicy: 'network-only' })
      loaded.push(...data.ideas.data)
      if (data.ideas.data.length < LIST_SIZE) {
        pages = page
      }
    }
    more.value = loaded
    pagesLoaded.value = Math.max(1, pages)
  } finally {
    loadingMore.value = false
  }
}
const loadMore = () => loadPages(pagesLoaded.value + 1)
watch(filter, () => {
  more.value = []
  pagesLoaded.value = 1
})
// The first page was refetched (after a mutation): bring the further pages up to date.
watch(() => result.value?.ideas, (_value, previous) => {
  if (previous && pagesLoaded.value > 1) {
    void loadPages(pagesLoaded.value)
  }
})
const { result: numbers } = useQuery(ideaCountsQuery, null, { fetchPolicy: 'cache-and-network' })

const counts = computed<Record<Filter, number | null>>(() => ({
  FOR_ME: numbers.value?.forMeOpen.paginatorInfo.total ?? null,
  ALL: numbers.value?.countAll.paginatorInfo.total ?? null,
  OPEN: numbers.value?.countOpen.paginatorInfo.total ?? null,
  ADOPTED: numbers.value?.countAdopted.paginatorInfo.total ?? null,
  DISCARDED: numbers.value?.countDiscarded.paginatorInfo.total ?? null
}))

/** The number of the chosen filter is the total of the list: the list query carries no paginator (complexity limit). */
const total = computed(() => counts.value[filter.value] ?? 0)
const hasMore = computed(() => ideas.value.length < total.value)

/** «Für mich» shows once the person has been sent a proposal, or while it is the chosen filter. */
const filters = computed<Filter[]>(() => [
  ...((numbers.value?.forMeAny.paginatorInfo.total ?? 0) > 0 || filter.value === 'FOR_ME' ? ['FOR_ME' as const] : []),
  'OPEN',
  'ADOPTED',
  'DISCARDED',
  'ALL'
])

const silent = { context: { silentErrors: true }, refetchQueries: ['Ideas', 'IdeaCounts', 'ProposalsForMe'] }
const { mutate: createIdea } = useMutation(createIdeaMutation, silent)
const { mutate: updateIdea } = useMutation(updateIdeaMutation, silent)
const { mutate: setStatus } = useMutation(setIdeaStatusMutation, silent)
const { mutate: deleteIdea } = useMutation(deleteIdeaMutation, silent)
const { mutate: discardProposal } = useMutation(discardIdeaMutation, silent)
const deletion = useDelete<string>(id => deleteIdea({ id }))
const { errors, pending, run } = useGraphqlForm()

// Create and edit share one dialog.
const dialogOpen = ref(false)
const editing = ref<Idea | null>(null)
const title = ref('')
const description = ref<Record<string, unknown> | null>(null)

function openDialog(idea: Idea | null = null) {
  editing.value = idea
  title.value = idea?.title ?? ''
  description.value = (idea?.description as Record<string, unknown> | null) ?? null
  errors.value = {}
  dialogOpen.value = true
}

async function save() {
  const input = { title: title.value.trim(), description: description.value }
  const target = editing.value
  const result = target
    ? await run(() => updateIdea({ id: target.id, input }))
    : await run(() => createIdea({ input }))

  if (result) {
    dialogOpen.value = false
    toast.add({ title: t(editing.value ? 'ideas.saved' : 'ideas.created'), color: 'success' })
  }
}

async function changeStatus(idea: Idea, status: 'OPEN' | 'DISCARDED') {
  await run(() => setStatus({ id: idea.id, status }))
}

function planWith(idea: Idea) {
  return navigateTo({ path: '/assistant', query: { idea: idea.id, ...(idea.project ? { project: idea.project.id } : {}) } })
}

function draftSummary(idea: Idea): string | null {
  const document = readPlan(idea.draft ?? null)

  const line = document ? countsText(newCounts(document), (kind, count) => t(`assistant.counts.${kind}`, { count }, count)) : null

  return line ? t('ideas.draftCounts', { list: line }) : null
}

function descriptionOf(idea: Idea): Record<string, unknown> | null {
  return (idea.description as Record<string, unknown> | null) ?? null
}

/** A proposal: an idea with an addressee. */
function isProposal(idea: Idea): boolean {
  return idea.addressedTo !== null && idea.addressedTo !== undefined
}

// Adopting: the dialog with the preview, then a message with a way to the project (no automatic jump: more proposals wait).
const adopting = ref<Idea | null>(null)
const adoptOpen = ref(false)

function startAdopt(idea: Idea) {
  adopting.value = idea
  adoptOpen.value = true
}

function adopted(outcome: { projectId: string | null, name: string }) {
  const projectId = outcome.projectId

  toast.add({
    title: t('ideas.adopted', { name: outcome.name }),
    color: 'success',
    ...(projectId ? { action: { label: t('ideas.open'), run: () => navigateTo(`/projects/${projectId}`) } } : {})
  })
  refreshAfterAdopt()
}

const { $apollo } = useNuxtApp()

function refreshAfterAdopt() {
  void $apollo.refetchQueries({ include: ['Ideas', 'IdeaCounts', 'ProposalsForMe', 'SidebarProjects'] })
}

// Discarding: in the card, no dialog: a field for an optional reason, then «Vorschlag verwerfen».
const discarding = ref<string | null>(null)
const reason = ref('')

function startDiscard(idea: Idea) {
  discarding.value = idea.id
  reason.value = ''
  errors.value = {}
  void nextTick(() => document.querySelector<HTMLElement>('[data-reason-field]')?.focus())
}

async function confirmDiscard(idea: Idea) {
  const done = await run(() => discardProposal({ id: idea.id, reason: reason.value.trim() || null }))

  if (done) {
    discarding.value = null
    toast.add({ title: t('ideas.discarded'), color: 'success' })
  }
}

function proposalTarget(idea: Idea): ProposalToAdopt {
  return { id: idea.id, title: idea.title, kind: idea.kind ?? null, draft: idea.draft ?? null, project: idea.project ?? null, author: idea.author }
}

function recipientText(idea: Idea): string {
  return idea.addressedTo?.id === viewer.value?.id ? t('ideas.forYou') : t('ideas.forPerson', { name: idea.addressedTo?.name ?? '' })
}

// The new-idea button and the filters are hidden in the calm view: the palette keeps them reachable.
useCommands(() => [
  { id: 'ideas-new', label: t('ideas.new'), icon: 'plus', group: 'action' as const, run: () => openDialog() },
  ...(['FOR_ME', 'OPEN', 'ADOPTED', 'DISCARDED', 'ALL'] as Filter[]).map(value => ({
    id: `ideas-filter-${value}`,
    label: value === 'FOR_ME' ? t('ideas.forMeCommand') : `${t('ideas.title')}: ${t(`ideas.status.${value}`)}`,
    icon: value === 'FOR_ME' ? 'lightbulb' : 'filter',
    group: 'action' as const,
    run: () => choose(value)
  }))
])
</script>

<template>
  <PageFrame
    :title="t('ideas.title')"
    :breadcrumbs="[{ label: t('nav.workspace'), to: '/' }, { label: t('ideas.title') }]"
    :description="filter === 'FOR_ME' ? t('ideas.forMeIntro') : t('ideas.intro')"
  >
    <template #actions>
      <wa-button
        variant="brand"
        @click="openDialog()"
      >
        <wa-icon
          slot="start"
          name="plus"
        ></wa-icon>
        {{ t('ideas.new') }}
      </wa-button>
    </template>

    <div class="ideas-page wa-stack wa-gap-m">
      <div
        class="wa-cluster wa-gap-xs"
        role="group"
        :aria-label="t('ideas.filter')"
        data-zen="hide"
      >
        <wa-button
          v-for="value in filters"
          :key="value"
          size="small"
          :appearance="filter === value ? 'filled' : 'outlined'"
          :variant="filter === value ? 'brand' : 'neutral'"
          :aria-pressed="String(filter === value)"
          @click="choose(value)"
        >
          <TabLabel
            v-if="counts[value] !== null"
            :label="t(`ideas.status.${value}`)"
            :count="counts[value] ?? 0"
          />
          <template v-else>
            {{ t(`ideas.status.${value}`) }}
          </template>
        </wa-button>
      </div>

      <wa-skeleton
        v-if="loading && !result"
        effect="sheen"
        class="ideas-skeleton"
      ></wa-skeleton>
      <EmptyState
        v-else-if="!ideas.length"
        icon="lightbulb"
        :title="filter === 'FOR_ME' ? t('ideas.forMeEmpty') : t('ideas.empty')"
        :description="filter === 'FOR_ME' ? undefined : t('ideas.emptyDescription')"
      />

      <wa-card
        v-for="idea in ideas"
        :key="idea.id"
        class="idea"
      >
        <div class="wa-stack wa-gap-s">
          <div class="wa-split wa-gap-s">
            <h2 class="wa-heading-s">
              {{ idea.title }}
            </h2>
            <div class="wa-cluster wa-gap-xs">
              <wa-badge
                v-if="isProposal(idea) && idea.kind === 'PLAN'"
                variant="neutral"
                appearance="outlined"
              >
                {{ t('ideas.kind.plan', { project: idea.project?.name ?? '' }) }}
              </wa-badge>
              <wa-badge
                v-else-if="isProposal(idea)"
                variant="brand"
                appearance="outlined"
              >
                {{ t('ideas.kind.project') }}
              </wa-badge>
              <wa-badge
                v-if="!isProposal(idea) || idea.status !== 'OPEN'"
                :variant="idea.status === 'ADOPTED' ? 'success' : idea.status === 'DISCARDED' ? 'neutral' : 'brand'"
              >
                {{ t(`ideas.status.${idea.status}`) }}
              </wa-badge>
              <wa-badge
                v-else-if="idea.isDraftValid === false"
                variant="warning"
              >
                {{ t('ideas.check') }}
              </wa-badge>
            </div>
          </div>

          <p
            v-if="isProposal(idea)"
            class="idea-meta wa-cluster wa-gap-2xs"
          >
            <span>{{ t('ideas.proposalFrom', { name: idea.author.name }) }}</span>
            <AgentBadge v-if="idea.author.isAgent" />
            <span>· {{ recipientText(idea) }}</span>
            <span :title="formatDateTime(idea.createdAt, language)">· {{ formatRelative(idea.createdAt, language) }}</span>
          </p>

          <p
            v-if="isProposal(idea) && idea.status === 'ADOPTED'"
            class="idea-meta"
          >
            <template v-if="idea.adoptedProject">
              {{ idea.kind === 'PLAN' ? t('ideas.adoptedInto') : t('ideas.adoptedProject') }}
              <NuxtLink :to="`/projects/${idea.adoptedProject.id}`">
                {{ idea.adoptedProject.name }}
              </NuxtLink>
            </template>
            <template v-if="idea.adoptedBy">
              · {{ t('ideas.by', { name: idea.adoptedBy.name }) }}
            </template>
            <template v-if="idea.adoptedAt">
              · {{ formatDateTime(idea.adoptedAt, language) }}
            </template>
          </p>
          <p
            v-else-if="isProposal(idea) && idea.status === 'DISCARDED'"
            class="idea-meta"
          >
            <template v-if="idea.discardReason">
              {{ t('ideas.reason', { reason: idea.discardReason }) }} ·
            </template>
            <template v-if="idea.discardedBy">
              {{ t('ideas.by', { name: idea.discardedBy.name }) }}
            </template>
            <template v-if="idea.discardedAt">
              · {{ formatDateTime(idea.discardedAt, language) }}
            </template>
          </p>

          <AppCallout
            v-if="isProposal(idea) && idea.status === 'OPEN' && idea.isDraftValid === false"
            variant="warning"
            :title="t('ideas.invalid')"
          >
            <ul class="idea-problems">
              <li
                v-for="problem in idea.draftProblems"
                :key="problem"
              >
                {{ problem }}
              </li>
            </ul>
            <p v-if="idea.viewerCanAdopt">
              {{ t('ideas.invalidHint') }}
            </p>
          </AppCallout>

          <p
            v-if="!isProposal(idea)"
            class="idea-meta"
            data-zen="hide"
          >
            {{ formatDateTime(idea.createdAt, language) }}
            <template v-if="idea.project">
              · <NuxtLink :to="`/projects/${idea.project.id}`">
                {{ idea.project.name }}
              </NuxtLink>
            </template>
            <template v-if="!idea.viewerCanUpdate">
              · {{ idea.author.name }}
            </template>
            <template v-if="draftSummary(idea)">
              · {{ draftSummary(idea) }}
            </template>
          </p>
          <p
            v-else-if="draftSummary(idea)"
            class="idea-meta"
          >
            {{ draftSummary(idea) }}
          </p>

          <RichTextView :content="descriptionOf(idea)" />

          <p
            v-if="idea.todos.length"
            class="idea-meta"
          >
            {{ t('ideas.todos') }}
            <template
              v-for="(todo, index) in idea.todos"
              :key="todo.id"
            >
              <NuxtLink :to="`/projects/${todo.project.id}`">
                {{ todo.title }}
              </NuxtLink>{{ index < idea.todos.length - 1 ? ', ' : '' }}
            </template>
          </p>
        </div>

        <div
          v-if="isProposal(idea) && idea.viewerCanAdopt"
          slot="footer"
          class="wa-stack wa-gap-s"
        >
          <div
            v-if="discarding === idea.id"
            class="wa-stack wa-gap-xs"
          >
            <FormTextarea
              v-model="reason"
              data-reason-field
              :label="t('ideas.reasonLabel')"
              :hint="t('ideas.reasonHint')"
              :error="errors.reason"
              rows="2"
              maxlength="500"
            />
            <div class="wa-cluster wa-gap-xs">
              <wa-button
                size="small"
                variant="neutral"
                :loading="pending"
                @click="confirmDiscard(idea)"
              >
                {{ t('ideas.discardConfirm') }}
              </wa-button>
              <wa-button
                size="small"
                appearance="plain"
                variant="neutral"
                @click="discarding = null"
              >
                {{ t('common.cancel') }}
              </wa-button>
            </div>
          </div>
          <div
            v-else
            class="wa-cluster wa-gap-xs"
          >
            <wa-button
              size="small"
              variant="brand"
              :disabled="idea.isDraftValid === false"
              @click="startAdopt(idea)"
            >
              {{ idea.kind === 'PLAN' ? t('ideas.adoptPlan') : t('ideas.adoptProject') }}
            </wa-button>
            <wa-button
              size="small"
              variant="brand"
              appearance="outlined"
              @click="planWith(idea)"
            >
              <wa-icon
                slot="start"
                name="wand-magic-sparkles"
              ></wa-icon>
              {{ t('ideas.adjust') }}
            </wa-button>
            <wa-button
              size="small"
              appearance="plain"
              variant="neutral"
              @click="startDiscard(idea)"
            >
              {{ t('ideas.discard') }}
            </wa-button>
          </div>
          <p
            v-if="idea.isDraftValid === false"
            class="idea-meta"
          >
            {{ t('ideas.adoptLocked') }}
          </p>
        </div>
        <div
          v-else-if="idea.viewerCanUpdate"
          slot="footer"
          class="wa-cluster wa-gap-xs"
        >
          <wa-button
            v-if="idea.status === 'OPEN'"
            size="small"
            variant="brand"
            appearance="outlined"
            @click="planWith(idea)"
          >
            <wa-icon
              slot="start"
              name="wand-magic-sparkles"
            ></wa-icon>
            {{ t('ideas.plan') }}
          </wa-button>
          <wa-button
            size="small"
            appearance="plain"
            variant="neutral"
            @click="openDialog(idea)"
          >
            {{ t('ideas.edit') }}
          </wa-button>
          <wa-button
            v-if="idea.status === 'OPEN'"
            size="small"
            appearance="plain"
            variant="neutral"
            @click="changeStatus(idea, 'DISCARDED')"
          >
            {{ t('ideas.discard') }}
          </wa-button>
          <wa-button
            v-else-if="idea.status === 'DISCARDED'"
            size="small"
            appearance="plain"
            variant="neutral"
            @click="changeStatus(idea, 'OPEN')"
          >
            {{ t('ideas.reopen') }}
          </wa-button>
          <wa-button
            size="small"
            appearance="plain"
            variant="danger"
            @click="deletion.remove(idea.id)"
          >
            {{ t('ideas.delete') }}
          </wa-button>
        </div>
      </wa-card>

      <div
        v-if="hasMore"
        class="wa-cluster wa-gap-s wa-align-items-center"
      >
        <wa-button
          appearance="outlined"
          variant="neutral"
          data-load-more
          :loading="loadingMore"
          @click="loadMore"
        >
          {{ t('ideas.loadMore') }}
        </wa-button>
        <span class="idea-meta">{{ t('ideas.shownOf', { shown: ideas.length, total }) }}</span>
      </div>

      <div
        v-if="ideas.length"
        data-zen="hide"
      >
        <wa-button
          appearance="plain"
          variant="neutral"
          @click="openDialog()"
        >
          <wa-icon
            slot="start"
            name="plus"
          ></wa-icon>
          {{ t('ideas.new') }}
        </wa-button>
      </div>
    </div>

    <IdeaAdoptDialog
      v-if="adopting"
      v-model:open="adoptOpen"
      :idea="proposalTarget(adopting)"
      @adopted="adopted"
      @assistant="planWith(adopting)"
    />

    <AppDialog
      v-model:open="dialogOpen"
      :label="editing ? t('ideas.edit') : t('ideas.new')"
    >
      <form
        class="wa-stack wa-gap-m"
        @submit.prevent="save"
      >
        <FormInput
          v-model="title"
          :label="t('ideas.fieldTitle')"
          :error="errors.title"
          required
          autofocus
        />
        <div class="wa-stack wa-gap-2xs">
          <span class="wa-caption-m">{{ t('ideas.fieldDescription') }}</span>
          <RichTextEditor
            v-model="description"
            :placeholder="t('ideas.descriptionPlaceholder')"
          />
          <p
            v-if="errors.description"
            class="wa-caption-s"
            data-form-error
          >
            {{ errors.description }}
          </p>
        </div>
        <button
          type="submit"
          hidden
        />
      </form>
      <template #footer>
        <wa-button
          appearance="plain"
          variant="neutral"
          @click="dialogOpen = false"
        >
          {{ t('common.cancel') }}
        </wa-button>
        <wa-button
          variant="brand"
          :loading="pending"
          :disabled="title.trim().length < 2"
          @click="save"
        >
          {{ t('common.save') }}
        </wa-button>
      </template>
    </AppDialog>
  </PageFrame>
</template>

<style scoped>
.ideas-page {
  max-inline-size: 48rem;
}

.ideas-skeleton {
  block-size: 6rem;
}

.idea {
  inline-size: 100%;
}

.idea-problems {
  margin: 0;
  padding-inline-start: var(--wa-space-l);
}

.idea-meta {
  margin: 0;
  color: var(--wa-color-text-quiet);
  font-size: var(--wa-font-size-s);
}
</style>
