import { useQuery } from '@vue/apollo-composable'
import type { FormSelectItem } from '~/components/form/Select.vue'
import type { KanbanFilterInput } from '~/graphql/generated/graphql'
import { kanbanMilestonesQuery } from '~/graphql/kanban'
import { helpDone } from '~/utils/help-done'
import { milestoneName } from '~/utils/kanban'

/** The help knows the choice of the milestones by this id. */
export const HELP_KANBAN_SCOPE = 'kanban.scope'

/**
 * Which milestones the board is about (docs/ux-kanban.md §4): the ones not released yet (default), all, or a single
 * one. The choice is remembered per project in this browser and stands in the address when it is not the default. The
 * address wins over what is remembered and is not remembered itself.
 */
export function useKanbanScope(projectId: Ref<string>) {
  const { t } = useI18n()
  const route = useRoute()
  const router = useRouter()
  const { result, error, refetch } = useQuery(kanbanMilestonesQuery, () => ({ projectId: projectId.value }), { fetchPolicy: 'cache-and-network' })

  const milestones = computed(() => result.value?.project?.milestones ?? [])
  const isReleasedOne = (milestone: (typeof milestones.value)[number]) => milestone.release?.status === 'RELEASED'
  const isReleased = (milestoneId: string) => milestones.value.some(one => one.id === milestoneId && isReleasedOne(one))
  /** Without a release nobody has to know what one is: the board shows all milestones. */
  const withReleases = computed(() => milestones.value.some(isReleasedOne))
  const standard = computed(() => (withReleases.value ? 'unreleased' : 'all'))

  const key = computed(() => `mollo.kanban.${projectId.value}.scope`)

  function remembered(): string | null {
    try {
      return localStorage.getItem(key.value)
    } catch {
      return null
    }
  }

  function known(value: unknown): value is string {
    return value === 'all' || (value === 'unreleased' && withReleases.value) || milestones.value.some(milestone => milestone.id === value)
  }

  const stored = ref(remembered())
  /** Only once the milestones are there is it known whether an id still exists. */
  const ready = computed(() => result.value !== undefined)
  const scope = computed(() => [route.query.milestones, stored.value].find(known) ?? standard.value)
  const milestone = computed(() => milestones.value.find(candidate => candidate.id === scope.value) ?? null)

  const filter = computed<KanbanFilterInput>(() => milestone.value
    ? { milestoneId: milestone.value.id }
    : { scope: scope.value === 'all' ? 'ALL' : 'UNRELEASED' })

  function writeAddress(value: string): void {
    const { milestones: _milestones, ...query } = route.query

    void router.replace({ query: value === standard.value ? query : { ...query, milestones: value } })
  }

  /** Chosen by the person, but not on the board yet. */
  let pending = false

  function choose(value: string): void {
    try {
      localStorage.setItem(key.value, value)
    } catch {
      // Storage blocked: the choice holds for this visit, in the address.
    }
    pending = true
    stored.value = value
    writeAddress(value)
  }

  /** The board shows the choice: now it is done for the help. */
  function confirm(): void {
    if (pending) {
      pending = false
      helpDone(HELP_KANBAN_SCOPE)
    }
  }

  // What is remembered goes into the address too, so a copied link shows the same board.
  watch(ready, (isReady) => {
    if (isReady && route.query.milestones === undefined && scope.value !== standard.value) {
      writeAddress(scope.value)
    }
  }, { immediate: true })

  const items = computed<FormSelectItem[]>(() => {
    const item = (milestone: (typeof milestones.value)[number], group: string) => ({ value: milestone.id, label: milestoneName(milestone), group })
    const all = { value: 'all', label: t('kanban.scope.all') }

    if (!withReleases.value) {
      return [all, ...milestones.value.map(milestone => item(milestone, ''))]
    }

    return [
      { value: 'unreleased', label: t('kanban.scope.unreleased') },
      all,
      ...milestones.value.filter(milestone => !isReleasedOne(milestone)).map(milestone => item(milestone, t('kanban.scope.groupUnreleased'))),
      ...milestones.value.filter(isReleasedOne).map(milestone => item(milestone, t('kanban.scope.groupReleased')))
    ]
  })

  /** Does the board show the tasks of this milestone? */
  function includes(milestoneId: string): boolean {
    if (milestone.value) {
      return milestone.value.id === milestoneId
    }

    return scope.value === 'all' || !isReleased(milestoneId)
  }

  /** The scope in the line of text, for example «17 unreleased milestones». */
  function describe(count: number): string {
    if (milestone.value) {
      return t('kanban.line.scopeOne', { title: milestoneName(milestone.value) })
    }

    return t(scope.value === 'unreleased' ? 'kanban.line.scopeUnreleased' : 'kanban.line.scopeAll', { count }, count)
  }

  return { ready, failed: computed(() => error.value !== null && !ready.value), retry: refetch, scope, milestone, milestones, withReleases, filter, items, choose, confirm, describe, includes, isReleased }
}
