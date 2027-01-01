<script setup lang="ts">
import { useApolloClient, useMutation, useQuery } from '@vue/apollo-composable'
import type { IdeasQuery } from '~/graphql/generated/graphql'
import { archiveIdeaMutation, createIdeaMutation, deleteIdeaMutation, discardIdeaMutation, ideaCountsQuery, ideaFilterOptionsQuery, ideaPlaceQuery, ideasQuery, setIdeaStatusMutation, unarchiveIdeaMutation, updateIdeaMutation } from '~/graphql/ideas'
import { sidebarProjectsQuery } from '~/graphql/projects'
import type { ProposalToAdopt } from '~/components/idea/AdoptDialog.vue'
import type { ActionMenuItem } from '~/components/ActionMenu.vue'
import { formatDate, formatDateTime, formatRelative } from '~/utils/dates'
import { helpDone } from '~/utils/help-done'
import { implementedDay, isImplemented, referenceUrl } from '~/utils/idea-implemented'
import { countsText, newCounts, readPlan } from '~/utils/assistant'

/**
 * The list of ideas, on «Arbeitsplatz > Ideen» (/ideas) and, with `projectId`, in the project (/projects/:id/ideas;
 * Auftrag 90). In the project the list is fixed to its ideas and has no project filter.
 *
 * Ideas (docs/auftrag-m6.md §6): private notes, optionally with the draft of
 * the assistant. Own ideas only (those with ideas.viewAny see all). An idea
 * can be planned with the assistant, discarded, reopened and deleted (trash,
 * with undo). Adopted ideas link to the todos that came from them.
 *
 * Proposals of agents (Auftrag 83/84, docs/ux-agenten.md 14): an idea with an addressee. The filter «Für mich» shows
 * the ones for the viewer, who adopts them (dialog with preview), adjusts them in the assistant or discards them with
 * an optional reason. The numbers of the filters come with the list in one request (UX rule 6).
 *
 * The archive (Auftrag 110) is a filter of its own and apart from the status; adopted ideas go there by themselves. The
 * other filters leave it out. An adopted idea says with what and when it was implemented.
 */
type Idea = IdeasQuery['ideas']['data'][number]
const props = defineProps<{
  /** The project whose ideas are shown; without it all ideas the person reads, with the project filter. */
  projectId?: string
}>()
type IdeaStatus = 'OPEN' | 'ADOPTED' | 'DISCARDED'
type Filter = 'FOR_ME' | 'ALL' | 'OPEN' | 'ADOPTED' | 'DISCARDED' | 'ARCHIVE'
/** The filters that are a status; the others ask in their own way. */
const STATUS_FILTERS: readonly Filter[] = ['OPEN', 'ADOPTED', 'DISCARDED']

const { t, localeProperties } = useI18n()
const toast = useToast()
const route = useRoute()
const router = useRouter()
const { viewer, can } = useViewer()
/** Capturing an idea needs ideas.create; people without it only read what is shown to the project. */
const canCreate = computed(() => can('IDEAS_CREATE'))
const language = computed(() => localeProperties.value.language ?? 'de-CH')

/** The filter in the address (for a link and for Back): ?filter=for-me. Without it «Für mich» when proposals wait, else «Offen». */
const filterKeys: Record<string, Filter> = { 'for-me': 'FOR_ME', 'all': 'ALL', 'open': 'OPEN', 'adopted': 'ADOPTED', 'discarded': 'DISCARDED', 'archive': 'ARCHIVE' }
// A link to ?idea=<id> (the palette, Auftrag 127) shows the idea wherever it is: all ideas, the card marked.
const ideaLink = typeof route.query.idea === 'string' ? route.query.idea : null
const filter = ref<Filter>(ideaLink ? 'ALL' : filterKeys[String(route.query.filter)] ?? ((viewer.value?.openProposalsForMe ?? 0) > 0 ? 'FOR_ME' : 'OPEN'))

/** What the chosen filter asks the API for; the list and the numbers of the project filter use the same. */
const filterVariables = () => ({
  status: STATUS_FILTERS.includes(filter.value) ? filter.value as IdeaStatus : null,
  forMe: filter.value === 'FOR_ME',
  archived: filter.value === 'ARCHIVE'
})

/**
 * The project filter (Auftrag 90), kept in the address so that reloading and sharing work: ?projects=1,4&none=1.
 * Below eight projects it is checkboxes, from eight a dropdown with several choices.
 */
const DROPDOWN_FROM = 8
const selectedProjects = ref<string[]>(props.projectId ? [] : String(route.query.projects ?? '').split(',').filter(id => /^\d+$/.test(id)))
const withoutProject = ref(!props.projectId && route.query.none === '1')

function writeProjectFilter() {
  void router.replace({
    query: {
      ...route.query,
      projects: selectedProjects.value.length ? selectedProjects.value.join(',') : undefined,
      none: withoutProject.value ? '1' : undefined
    }
  })
}

function toggleProject(id: string, on: boolean) {
  selectedProjects.value = on ? [...new Set([...selectedProjects.value, id])] : selectedProjects.value.filter(value => value !== id)
  writeProjectFilter()
}

function setWithoutProject(on: boolean) {
  withoutProject.value = on
  writeProjectFilter()
}

function chooseProjects(value: string | string[]) {
  const list = Array.isArray(value) ? value : value ? [value] : []
  withoutProject.value = list.includes('none')
  selectedProjects.value = list.filter(id => id !== 'none')
  writeProjectFilter()
}

/** The projects of the request: the one of the page, or the ones chosen in the filter. */
const scope = computed(() => props.projectId
  ? { projectIds: [props.projectId], withoutProject: null }
  : { projectIds: selectedProjects.value.length ? selectedProjects.value : null, withoutProject: withoutProject.value || null })

// The numbers of the project filter follow the chosen status, so they add up to the number of that pill (121 D1).
const { result: optionsResult } = useQuery(ideaFilterOptionsQuery, filterVariables, { fetchPolicy: 'cache-and-network', enabled: !props.projectId })
const projectOptions = computed(() => optionsResult.value?.ideaFilterOptions.projects ?? [])
const withoutCount = computed(() => optionsResult.value?.ideaFilterOptions.withoutProjectCount ?? 0)
const useDropdown = computed(() => projectOptions.value.length >= DROPDOWN_FROM)
const filterItems = computed(() => [
  ...projectOptions.value.map(option => ({ value: option.project.id, label: `${option.project.name} (${option.count})` })),
  { value: 'none', label: `${t('ideas.filterWithout')} (${withoutCount.value})` }
])
const chosenItems = computed(() => [...selectedProjects.value, ...(withoutProject.value ? ['none'] : [])])
function onDropdownChange(event: Event) {
  chooseProjects((event.target as HTMLSelectElement & { value: string | string[] }).value)
}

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
 * Ideas load in steps of eight: with all the fields of a proposal the API's limit on query complexity (500) allows about nine
 * per request (ten were 501 with the fields of Auftrag 90: updatedAt, visibleToProject).
 * The first page is the live query (the mutations refetch it); further pages are fetched by page number and kept in `more`.
 */
const LIST_SIZE = 8
const { $apollo } = useNuxtApp()
const { resolveClient } = useApolloClient()
const listVariables = (page: number | null = null) => ({
  ...filterVariables(),
  ...scope.value,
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
watch([filter, scope], () => {
  more.value = []
  pagesLoaded.value = 1
})
// The first page was refetched (after a mutation): bring the further pages up to date.
watch(() => result.value?.ideas, (_value, previous) => {
  if (previous && pagesLoaded.value > 1) {
    void loadPages(pagesLoaded.value)
  }
})
const { result: numbers } = useQuery(ideaCountsQuery, () => scope.value, { fetchPolicy: 'cache-and-network' })

const counts = computed<Record<Filter, number | null>>(() => ({
  // The list «Für mich» shows all proposals (also adopted and discarded); the pill counts the open ones (k-3080).
  FOR_ME: numbers.value?.forMeOpen.paginatorInfo.total ?? null,
  ALL: numbers.value?.countAll.paginatorInfo.total ?? null,
  OPEN: numbers.value?.countOpen.paginatorInfo.total ?? null,
  ADOPTED: numbers.value?.countAdopted.paginatorInfo.total ?? null,
  DISCARDED: numbers.value?.countDiscarded.paginatorInfo.total ?? null,
  ARCHIVE: numbers.value?.countArchive.paginatorInfo.total ?? null
}))

/** The number of the chosen filter is the total of the list: the list query carries no paginator (complexity limit). */
const total = computed(() => filter.value === 'FOR_ME' ? (numbers.value?.forMeAny.paginatorInfo.total ?? 0) : (counts.value[filter.value] ?? 0))
const hasMore = computed(() => ideas.value.length < total.value)

/** A status filter without hits while other ideas exist: say so and offer «Alle zeigen» (121 D4). */
const filteredEmpty = computed(() => STATUS_FILTERS.includes(filter.value) && ((counts.value.ALL ?? 0) > 0 || adoptedInArchive.value))

/** No adopted ideas here, but an archive: that is where they go (Auftrag 110). */
const adoptedInArchive = computed(() => filter.value === 'ADOPTED' && (counts.value.ARCHIVE ?? 0) > 0)

/** «Für mich» shows while a proposal to the person is outside the archive, or while it is the chosen filter. */
const filters = computed<Filter[]>(() => [
  ...((numbers.value?.forMeAny.paginatorInfo.total ?? 0) > 0 || filter.value === 'FOR_ME' ? ['FOR_ME' as const] : []),
  'OPEN',
  'ADOPTED',
  'DISCARDED',
  'ALL',
  'ARCHIVE'
])

const silent = { context: { silentErrors: true }, refetchQueries: ['Ideas', 'IdeaCounts', 'IdeaFilterOptions', 'ProposalsForMe', 'ProjectHeader'] }
const { mutate: createIdea } = useMutation(createIdeaMutation, silent)
const { mutate: updateIdea } = useMutation(updateIdeaMutation, silent)
const { mutate: setStatus } = useMutation(setIdeaStatusMutation, silent)
const { mutate: deleteIdea } = useMutation(deleteIdeaMutation, silent)
const { mutate: archiveIdea } = useMutation(archiveIdeaMutation, silent)
const { mutate: unarchiveIdea } = useMutation(unarchiveIdeaMutation, silent)
const { mutate: discardProposal } = useMutation(discardIdeaMutation, silent)
const deletion = useDelete<string>(id => deleteIdea({ id }))
const { errors, pending, run } = useGraphqlForm()

// Create and edit share one dialog.
const dialogOpen = ref(false)
const editing = ref<Idea | null>(null)
const title = ref('')
const description = ref<Record<string, unknown> | null>(null)
const projectField = ref('')
const shared = ref(false)
const statusField = ref<IdeaStatus>('OPEN')
/** The state of the idea when the dialog opened (updatedAt): somebody else's change in between is noticed. */
const baseline = ref<string | null>(null)
const conflict = ref(false)

const { result: projectsResult } = useQuery(sidebarProjectsQuery, null, { fetchPolicy: 'cache-first' })
const projectItems = computed(() => {
  const known = (projectsResult.value?.projects ?? []).map(project => ({ value: project.id, label: project.name }))
  const own = editing.value?.project

  return [
    { value: '', label: t('ideas.fieldProjectNone') },
    ...known,
    ...(own && !known.some(item => item.value === own.id) ? [{ value: own.id, label: own.name }] : [])
  ]
})
const statusItems = computed(() => (['OPEN', 'ADOPTED', 'DISCARDED'] as const).map(value => ({ value, label: t(`ideas.status.${value}`) })))
/** A private idea has a status to set; a proposal is adopted or discarded in its card. */
const statusEditable = computed(() => editing.value !== null && !isProposal(editing.value))

function openDialog(idea: Idea | null = null) {
  editing.value = idea
  title.value = idea?.title ?? ''
  description.value = (idea?.description as Record<string, unknown> | null) ?? null
  projectField.value = idea ? (idea.project?.id ?? '') : (props.projectId ?? '')
  shared.value = idea?.visibleToProject ?? false
  statusField.value = (idea?.status ?? 'OPEN') as IdeaStatus
  baseline.value = idea?.updatedAt ?? null
  conflict.value = false
  errors.value = {}
  dialogOpen.value = true
}

/** The focus goes to the title when the dialog has opened (Web Awesome would leave it on the dialog; 121 D6). */
function focusTitle(event: Event) {
  if (event.target === event.currentTarget) {
    (event.currentTarget as HTMLElement).querySelector<HTMLElement>('[data-idea-title]')?.focus()
  }
}

async function save() {
  const target = editing.value
  const input = {
    title: title.value.trim(),
    description: description.value,
    projectId: projectField.value || null,
    visibleToProject: projectField.value ? shared.value : false
  }
  const result = target
    ? await run(() => updateIdea({ id: target.id, input: { ...input, ifUpdatedAt: conflict.value ? null : baseline.value } }))
    : await run(() => createIdea({ input }))

  if (!result) {
    if (target && errors.value.ifUpdatedAt) {
      // Somebody else saved in between: take over the new state, keep the entries; saving again overwrites (last one wins).
      errors.value = {}
      conflict.value = true
      await $apollo.refetchQueries({ include: ['Ideas'] })
      baseline.value = ideas.value.find(idea => idea.id === target.id)?.updatedAt ?? baseline.value
    }

    return
  }

  const changed = target && statusEditable.value && statusField.value !== target.status
    ? await run(() => setStatus({ id: target.id, status: statusField.value }))
    : null

  dialogOpen.value = false

  if (target && changed && statusField.value === 'ADOPTED' && !target.archivedAt) {
    toArchive('ideas.adoptedArchived', target)
  } else {
    toast.add({ title: t(target ? 'ideas.saved' : 'ideas.created'), color: 'success' })
  }
}

/**
 * An idea that leaves the shown list by an action (reopen, discard) does not just vanish: a message says where it is now,
 * with «Zeigen» (changes the filter and marks the card; 121 D3).
 */
async function changeStatus(idea: Idea, status: 'OPEN' | 'DISCARDED', why: string | null = null) {
  const done = await run(() => setStatus({ id: idea.id, status, reason: why }))

  if (done) {
    discarding.value = null
    toast.add({
      title: t(status === 'OPEN' ? 'ideas.reopened' : 'ideas.discardedIdea', { title: idea.title }),
      color: 'success',
      // An archived idea stays in the archive, whatever its status becomes.
      ...(filter.value !== 'ALL' && !idea.archivedAt ? { action: { label: t('ideas.show'), run: () => show(idea.id, status) } } : {})
    })
  }
}

/** An idea left the list for the archive: the message says so and leads there. */
function toArchive(message: string, idea: { id: string, title: string }) {
  toast.add({
    title: t(message, { title: idea.title }),
    color: 'success',
    action: { label: t('ideas.show'), run: () => show(idea.id, 'ARCHIVE') }
  })
}

async function archive(idea: Idea) {
  if (await run(() => archiveIdea({ id: idea.id }))) {
    helpDone('ideas.archive')
    toArchive('ideas.archived', idea)
  }
}

async function restore(idea: Idea) {
  if (await run(() => unarchiveIdea({ id: idea.id }))) {
    toast.add({
      title: t('ideas.unarchived', { title: idea.title }),
      color: 'success',
      action: { label: t('ideas.show'), run: () => show(idea.id, idea.status) }
    })
  }
}

// Marking an open idea as implemented: one dialog for the whole list.
const implementing = ref<Idea | null>(null)
const implementOpen = ref(false)

/** Only the author deletes; the recipient of a proposal and admins may change an idea, not delete it. */
function mayDelete(idea: Idea): boolean {
  return idea.viewerCanUpdate && idea.author.id === viewer.value?.id
}

/** The rarer actions of an idea behind "…": what keeps it comes before Delete. Restore is a button: in the archive it is the main one. */
function menuItems(idea: Idea): ActionMenuItem[][] {
  const keep: ActionMenuItem[] = []

  if (idea.viewerCanMarkImplemented && idea.status === 'OPEN') {
    keep.push({
      label: t('ideas.markImplemented'),
      icon: 'check',
      help: 'ideas.markImplemented',
      onSelect: () => {
        implementing.value = idea
        implementOpen.value = true
      }
    })
  }
  if (idea.viewerCanArchive && !idea.archivedAt) {
    keep.push({ label: t('ideas.archive'), icon: 'box-archive', help: 'ideas.archive', onSelect: () => void archive(idea) })
  }

  return [keep, mayDelete(idea) ? [{ label: t('ideas.delete'), icon: 'trash', color: 'error' as const, onSelect: () => void deletion.remove(idea.id) }] : []]
    .filter(group => group.length > 0)
}

/** Shows an idea in the list: the filter of its status, the card marked and scrolled into view. */
const highlighted = ref<string | null>(ideaLink ?? (typeof route.query.highlight === 'string' ? route.query.highlight : null))

function show(id: string, status: Filter) {
  highlighted.value = id
  if (filter.value !== status) {
    choose(status)
  }
}

/** A link names only the idea: an archived one is under «Archiv», every other one under «Alle». */
async function openLinked(id: string) {
  const { data } = await resolveClient().query({ query: ideaPlaceQuery, variables: { id }, fetchPolicy: 'network-only', context: { silentErrors: true } })

  if (data?.idea?.archivedAt) {
    filter.value = 'ARCHIVE'
  }
}

if (highlighted.value) {
  void openLinked(highlighted.value).catch(() => {})
}
watch(() => route.query.idea, (value) => {
  if (typeof value === 'string') {
    highlighted.value = value
    filter.value = 'ALL'
    void openLinked(value).catch(() => {})
  }
})
watch(() => route.query.highlight, (value) => {
  highlighted.value = typeof value === 'string' ? value : null
  if (highlighted.value) {
    void openLinked(highlighted.value).catch(() => {})
  }
})
watch([highlighted, ideas], async ([id]) => {
  if (!id || !ideas.value.some(idea => idea.id === id)) {
    return
  }

  await nextTick()
  document.getElementById(`idea-${id}`)?.scrollIntoView({ block: 'center', behavior: 'smooth' })
  setTimeout(() => {
    if (highlighted.value === id) {
      highlighted.value = null
    }
  }, 4000)
})

/** The words before the todos or the reference of an idea. */
function originText(idea: Idea): string {
  if (!isImplemented(idea)) {
    return t('ideas.todos')
  }

  const day = implementedDay(idea)
  const date = day ? formatDate(day, language.value) : ''

  return idea.todos.length ? t('ideas.implementedIn', { date }, idea.todos.length) : t('ideas.implementedWith', { date })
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

function adopted(outcome: { projectId: string | null, name: string, created: boolean }) {
  const projectId = outcome.projectId

  toast.add({
    // A new project says «created»; a plan or a proposal put into an existing project says where it went (I-1).
    title: t(outcome.created ? 'ideas.adopted' : 'ideas.adoptedAdded', { name: outcome.name }),
    color: 'success',
    ...(projectId ? { action: { label: t('ideas.open'), run: () => navigateTo(`/projects/${projectId}`) } } : {})
  })
  refreshAfterAdopt()
}

function refreshAfterAdopt() {
  void $apollo.refetchQueries({ include: ['Ideas', 'IdeaCounts', 'IdeaFilterOptions', 'ProposalsForMe', 'ProjectHeader', 'SidebarProjects'] })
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
    toast.add({
      title: t('ideas.discarded'),
      color: 'success',
      ...(filter.value !== 'ALL' && filter.value !== 'DISCARDED' ? { action: { label: t('ideas.show'), run: () => show(idea.id, 'DISCARDED') } } : {})
    })
  }
}

/** Discarding an own idea: the same field for an optional reason as for a proposal, no dialog (Auftrag 121 D8). */
function confirmDiscardOwn(idea: Idea) {
  return changeStatus(idea, 'DISCARDED', reason.value.trim() || null)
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
  ...(['FOR_ME', 'OPEN', 'ADOPTED', 'DISCARDED', 'ALL', 'ARCHIVE'] as Filter[]).map(value => ({
    id: `ideas-filter-${value}`,
    label: value === 'FOR_ME' ? t('ideas.forMeCommand') : `${t('ideas.title')}: ${t(`ideas.status.${value}`)}`,
    icon: value === 'FOR_ME' ? 'lightbulb' : 'filter',
    group: 'action' as const,
    run: () => choose(value)
  }))
])

defineExpose({ openDialog, filter })
</script>

<template>
  <div class="ideas-list">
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

      <div
        v-if="!projectId && (projectOptions.length || selectedProjects.length || withoutProject)"
        class="ideas-projects"
        data-zen="hide"
        data-help="ideas-project-filter"
      >
        <wa-select
          v-if="useDropdown"
          multiple
          with-clear
          size="small"
          :label="t('ideas.filterProjects')"
          :placeholder="t('ideas.filterProjectsAll')"
          max-options-visible="2"
          :value.prop="chosenItems"
          @change="onDropdownChange"
        >
          <wa-option
            v-for="item in filterItems"
            :key="item.value"
            :value="item.value"
          >
            {{ item.label }}
          </wa-option>
        </wa-select>
        <fieldset
          v-else
          class="ideas-projects-group"
        >
          <legend class="idea-meta">
            {{ t('ideas.filterProjects') }}
          </legend>
          <FormCheckbox
            v-for="option in projectOptions"
            :key="option.project.id"
            :model-value="selectedProjects.includes(option.project.id)"
            @update:model-value="toggleProject(option.project.id, $event)"
          >
            {{ option.project.name }} ({{ option.count }})
          </FormCheckbox>
          <FormCheckbox
            :model-value="withoutProject"
            @update:model-value="setWithoutProject($event)"
          >
            {{ t('ideas.filterWithout') }} ({{ withoutCount }})
          </FormCheckbox>
        </fieldset>
      </div>

      <p
        v-if="filter === 'ARCHIVE'"
        class="idea-meta"
      >
        {{ t('ideas.archiveIntro') }}
      </p>

      <LoadingState
        v-if="loading && !result"
      />
      <EmptyState
        v-else-if="!ideas.length && filteredEmpty"
        icon="lightbulb"
        :title="t(`ideas.emptyFiltered.${filter}`)"
        :description="adoptedInArchive ? t('ideas.adoptedInArchive') : undefined"
      >
        <wa-button
          v-if="adoptedInArchive"
          variant="neutral"
          appearance="outlined"
          @click="choose('ARCHIVE')"
        >
          {{ t('ideas.showArchive') }}
        </wa-button>
        <wa-button
          v-else
          variant="neutral"
          appearance="outlined"
          @click="choose('ALL')"
        >
          {{ t('ideas.showAll') }}
        </wa-button>
      </EmptyState>
      <EmptyState
        v-else-if="!ideas.length"
        icon="lightbulb"
        :title="filter === 'FOR_ME' ? t('ideas.forMeEmpty') : filter === 'ARCHIVE' ? t('ideas.archiveEmpty') : t('ideas.empty')"
        :description="filter === 'FOR_ME' || filter === 'ARCHIVE' ? undefined : `${t('ideas.emptyExplain')} ${t('ideas.emptyDescription')}`"
      >
        <wa-button
          v-if="filter !== 'FOR_ME' && filter !== 'ARCHIVE' && canCreate"
          variant="brand"
          @click="openDialog()"
        >
          <wa-icon
            slot="start"
            name="plus"
          ></wa-icon>
          {{ t('ideas.capture') }}
        </wa-button>
      </EmptyState>

      <wa-card
        v-for="idea in ideas"
        :id="`idea-${idea.id}`"
        :key="idea.id"
        class="idea"
        :class="{ 'idea-highlight': highlighted === idea.id }"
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
            <template v-if="idea.project && !projectId">
              · <NuxtLink :to="`/projects/${idea.project.id}`">
                {{ idea.project.name }}
              </NuxtLink>
            </template>
            <template v-if="idea.author.id !== viewer?.id">
              · {{ idea.author.name }}
            </template>
            <template v-if="idea.visibleToProject">
              · {{ t('ideas.shared') }}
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

          <p
            v-if="!isProposal(idea) && idea.status === 'DISCARDED' && idea.discardReason"
            class="idea-meta"
          >
            {{ t('ideas.reason', { reason: idea.discardReason }) }}
          </p>

          <RichTextView :content="descriptionOf(idea)" />

          <p
            v-if="isImplemented(idea) || idea.todos.length"
            :class="isImplemented(idea) ? 'idea-implemented' : 'idea-meta'"
          >
            {{ originText(idea) }}
            <template
              v-for="(todo, index) in idea.todos"
              :key="todo.id"
            >
              <NuxtLink :to="`/projects/${todo.project.id}?todo=${todo.id}&focus=1`">t-{{ todo.id }} {{ todo.title }}</NuxtLink>{{ index < idea.todos.length - 1 ? ', ' : '' }}
            </template>
            <template v-if="isImplemented(idea) && idea.implementedRef">
              <span v-if="idea.todos.length"> · </span>
              <a
                v-if="referenceUrl(idea.implementedRef)"
                :href="referenceUrl(idea.implementedRef)!"
                target="_blank"
                rel="noopener noreferrer"
              >{{ idea.implementedRef }}</a>
              <template v-else>
                {{ idea.implementedRef }}
              </template>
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
            <wa-button
              v-if="idea.viewerCanArchive && idea.archivedAt"
              size="small"
              appearance="plain"
              variant="neutral"
              @click="restore(idea)"
            >
              {{ t('ideas.unarchive') }}
            </wa-button>
            <ActionMenu
              v-if="menuItems(idea).length"
              :items="menuItems(idea)"
              :label="t('ideas.actions', { title: idea.title })"
            />
          </div>
          <p
            v-if="idea.isDraftValid === false"
            class="idea-meta"
          >
            {{ t('ideas.adoptLocked') }}
          </p>
        </div>
        <div
          v-else-if="idea.viewerCanUpdate && discarding === idea.id"
          slot="footer"
          class="wa-stack wa-gap-xs"
        >
          <FormTextarea
            v-model="reason"
            data-reason-field
            :label="t('ideas.reasonLabel')"
            :error="errors.reason"
            rows="2"
            maxlength="500"
          />
          <div class="wa-cluster wa-gap-xs">
            <wa-button
              size="small"
              variant="neutral"
              :loading="pending"
              @click="confirmDiscardOwn(idea)"
            >
              {{ t('ideas.discard') }}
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
          v-else-if="idea.viewerCanUpdate || idea.viewerCanArchive"
          slot="footer"
          class="wa-cluster wa-gap-xs"
        >
          <wa-button
            v-if="idea.viewerCanUpdate && idea.status === 'OPEN'"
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
            v-if="idea.viewerCanUpdate"
            size="small"
            appearance="plain"
            variant="neutral"
            @click="openDialog(idea)"
          >
            {{ t('ideas.edit') }}
          </wa-button>
          <wa-button
            v-if="idea.viewerCanUpdate && idea.status === 'OPEN'"
            size="small"
            appearance="plain"
            variant="neutral"
            @click="startDiscard(idea)"
          >
            {{ t('ideas.discard') }}
          </wa-button>
          <wa-button
            v-else-if="idea.viewerCanUpdate && idea.status === 'DISCARDED'"
            size="small"
            appearance="plain"
            variant="neutral"
            @click="changeStatus(idea, 'OPEN')"
          >
            {{ t('ideas.reopen') }}
          </wa-button>
          <wa-button
            v-if="idea.viewerCanArchive && idea.archivedAt"
            size="small"
            appearance="plain"
            variant="neutral"
            @click="restore(idea)"
          >
            {{ t('ideas.unarchive') }}
          </wa-button>
          <ActionMenu
            v-if="menuItems(idea).length"
            :items="menuItems(idea)"
            :label="t('ideas.actions', { title: idea.title })"
          />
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
        v-if="ideas.length && canCreate"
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

    <IdeaImplementedDialog
      v-if="implementing"
      :key="implementing.id"
      v-model:open="implementOpen"
      :idea="implementing"
      @done="toArchive('ideas.implementedArchived', implementing)"
    />

    <AppDialog
      v-model:open="dialogOpen"
      :label="editing ? t('ideas.edit') : t('ideas.new')"
      @wa-after-show="focusTitle"
    >
      <form
        class="wa-stack wa-gap-m"
        @submit.prevent="save"
      >
        <FormInput
          v-model="title"
          :label="t('ideas.fieldTitle')"
          :error="errors.title"
          data-idea-title
          required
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
        <FormSelect
          v-model="projectField"
          :items="projectItems"
          :label="t('ideas.fieldProject')"
          :error="errors.projectId"
        />
        <FormSwitch
          v-model="shared"
          :label="t('ideas.fieldShared')"
          :hint="errors.visibleToProject || t('ideas.fieldSharedHint')"
          :disabled="!projectField"
        />
        <FormSelect
          v-if="statusEditable"
          v-model="statusField"
          :items="statusItems"
          :label="t('ideas.fieldStatus')"
        />
        <AppCallout
          v-if="conflict"
          variant="warning"
          :title="t('ideas.conflict')"
        />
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
  </div>
</template>

<style scoped>
.ideas-page {
  max-inline-size: 48rem;
}

.ideas-projects {
  display: flex;
  flex-wrap: wrap;
  gap: var(--wa-space-s);
}

.ideas-projects-group {
  display: flex;
  flex-wrap: wrap;
  gap: var(--wa-space-xs) var(--wa-space-l);
  margin: 0;
  padding: 0;
  border: 0;
}

.idea {
  inline-size: 100%;
}

.idea-highlight {
  outline: var(--wa-focus-ring);
  outline-offset: var(--wa-space-3xs);
}

.idea-problems {
  margin: 0;
  padding-inline-start: var(--wa-space-l);
}

.idea-implemented {
  margin: 0;
}

.idea-meta {
  margin: 0;
  color: var(--wa-color-text-quiet);
  font-size: var(--wa-font-size-s);
}
</style>
