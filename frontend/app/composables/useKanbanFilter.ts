import type { FormSelectItem } from '~/components/form/Select.vue'
import type { PersonOption } from '~/components/form/PersonSelect.vue'
import { helpDone } from '~/utils/help-done'

export const HELP_KANBAN_PERSON = 'kanban.person'

const BRAND = 'var(--wa-color-brand-60)'
const labelColor = (color: string) => `var(--wa-color-${color.toLowerCase()}-60)`

/**
 * Whose tasks and which label the board shows (docs/ux-kanban.md §3.1, §7); both must match. The choice is only in the
 * address (`?person=me|none|<id>&label=<id>`), so reload, back and links keep it, and nobody finds a half-empty board
 * the next day.
 */
export function useKanbanFilter(options: {
  /** Members of the project by name; null while they are loading. */
  members: Ref<readonly PersonOption[] | null>
  /** People who are no longer members but still have tasks here; null while the board is loading. */
  former: Ref<readonly PersonOption[] | null>
  /** The labels of the project; null while they are loading. */
  labels: Ref<readonly { id: string, name: string, color: string, position: number }[] | null>
}) {
  const { t } = useI18n()
  const route = useRoute()
  const router = useRouter()
  const { viewer } = useViewer()

  const people = computed(() => [...(options.members.value ?? []), ...(options.former.value ?? [])])
  const isMember = computed(() => options.members.value?.some(member => member.id === viewer.value?.id) ?? false)

  /** What the address asks for is kept while it is not known yet whether it exists; what does not exist is no filter. */
  const person = computed(() => {
    const asked = route.query.person

    if (typeof asked !== 'string') {
      return null
    }
    if (asked === 'me') {
      return isMember.value ? asked : null
    }
    const known = asked === 'none' || people.value.some(one => one.id === asked) || (options.former.value === null && /^\d+$/.test(asked))

    return known ? asked : null
  })
  const label = computed(() => options.labels.value?.find(one => one.id === route.query.label) ?? null)

  /** The board can be asked for: members and labels are there, if the address needs them. */
  const ready = computed(() => (route.query.person === undefined || options.members.value !== null)
    && (route.query.label === undefined || options.labels.value !== null))

  let pending = false

  function write(changes: { person?: string | null, label?: string | null }) {
    const next = { person: person.value, label: label.value?.id ?? null, ...changes }
    const { person: _person, label: _label, ...query } = route.query

    return router.replace({ query: { ...query, ...(next.person ? { person: next.person } : {}), ...(next.label ? { label: next.label } : {}) } })
  }

  function choosePerson(value: string | null): void {
    pending = true
    void write({ person: value })
  }

  const reset = () => write({ person: null, label: null })

  /** The board shows the choice: now it is done for the help. */
  function confirm(): void {
    if (pending) {
      pending = false
      helpDone(HELP_KANBAN_PERSON)
    }
  }

  const personOption = (one: PersonOption, group: string): FormSelectItem => ({
    value: one.id,
    label: one.name,
    group,
    avatar: { name: one.name, src: one.avatarUrl, isAgent: one.isAgent }
  })

  const personItems = computed<FormSelectItem[]>(() => [
    { value: 'all', label: t('kanban.person.everyone') },
    ...(isMember.value ? [{ value: 'me', label: t('kanban.person.me') }] : []),
    { value: 'none', label: t('kanban.person.none') },
    ...people.value.map(one => personOption(one, t('kanban.person.members')))
  ])
  const labelItems = computed<FormSelectItem[]>(() => [
    { value: 'all', label: t('labels.allLabels') },
    ...[...(options.labels.value ?? [])]
      .sort((a, b) => a.position - b.position)
      .map(one => ({ value: one.id, label: one.name, dot: labelColor(one.color) }))
  ])

  /** The names of what is filtered by, for the line of text. */
  const names = computed(() => [
    ...(person.value ? [personItems.value.find(item => item.value === person.value)?.label ?? ''] : []),
    ...(label.value ? [label.value.name] : [])
  ].filter(Boolean))

  /** Does a task pass the filter? For tasks the board does not show (yet). */
  function matches(task: { assigneeId: string | null, labelIds: readonly string[] }): boolean {
    const wanted = person.value === 'me' ? viewer.value?.id : person.value
    const personMatches = !wanted || (wanted === 'none' ? task.assigneeId === null : task.assigneeId === wanted)

    return personMatches && (!label.value || task.labelIds.includes(label.value.id))
  }

  return {
    ready,
    person,
    label,
    active: computed(() => person.value !== null || label.value !== null),
    names,
    personItems,
    labelItems,
    /** For v-model of the fields: 'all' is no filter. */
    chosenPerson: computed({ get: () => person.value ?? 'all', set: value => choosePerson(value === 'all' ? null : value) }),
    chosenLabel: computed({ get: () => label.value?.id ?? 'all', set: value => void write({ label: value === 'all' ? null : value }) }),
    personAccent: computed(() => (person.value ? BRAND : undefined)),
    labelAccent: computed(() => (label.value ? labelColor(label.value.color) : undefined)),
    choosePerson,
    reset,
    confirm,
    matches
  }
}
