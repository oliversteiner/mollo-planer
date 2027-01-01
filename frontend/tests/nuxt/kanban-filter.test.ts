import { mountSuspended } from '@nuxt/test-utils/runtime'
import { flushPromises } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { useKanbanFilter } from '~/composables/useKanbanFilter'

const anna = { id: '1', name: 'Anna' }
const bot = { id: '2', name: 'Bot', isAgent: true }
const labels = [{ id: '7', name: 'Bug', color: 'RED', position: 1 }, { id: '8', name: 'Feature', color: 'GREEN', position: 0 }]

/** The composable needs a component (route, router); the former members come later, like the board. */
async function mounted(address: string, viewerId = '1') {
  let filter!: ReturnType<typeof useKanbanFilter>
  const former = ref<{ id: string, name: string }[] | null>(null)
  useViewer().viewer.value = { id: viewerId } as never
  await useRouter().replace(address)
  await mountSuspended(defineComponent({
    setup() {
      filter = useKanbanFilter({ members: ref([anna, bot]), former, labels: ref(labels) })

      return () => h('div')
    }
  }), { route: false })
  await flushPromises()

  return { filter, former }
}

describe('useKanbanFilter', () => {
  beforeEach(async () => useNuxtApp().$i18n.setLocale('en'))

  it('reads person and label from the address; both must match', async () => {
    const { filter } = await mounted('/?person=me&label=7')

    expect(filter.names.value).toEqual(['My tasks', 'Bug'])
    expect(filter.matches({ assigneeId: '1', labelIds: ['7'] })).toBe(true)
    expect(filter.matches({ assigneeId: '1', labelIds: ['8'] })).toBe(false)
    expect(filter.matches({ assigneeId: '2', labelIds: ['7'] })).toBe(false)
  })

  it('knows «unassigned»', async () => {
    const { filter } = await mounted('/?person=none')

    expect(filter.matches({ assigneeId: null, labelIds: [] })).toBe(true)
    expect(filter.matches({ assigneeId: '1', labelIds: [] })).toBe(false)
  })

  it('leaves «My tasks» out for someone who is not a member', async () => {
    const { filter } = await mounted('/?person=me', '99')

    expect(filter.active.value).toBe(false)
    expect(filter.personItems.value.map(item => item.value)).toEqual(['all', 'none', '1', '2'])
  })

  it('keeps an unknown person until the board says who else has tasks', async () => {
    const { filter, former } = await mounted('/?person=5')
    expect(filter.person.value).toBe('5')

    former.value = [{ id: '5', name: 'Zoe' }]
    expect(filter.names.value).toEqual(['Zoe'])
    expect(filter.personItems.value.at(-1)?.label).toBe('Zoe')

    former.value = []
    expect(filter.active.value).toBe(false)
  })

  it('colours a field only while it filters: the label in its colour, the person in brand', async () => {
    const plain = (await mounted('/')).filter
    expect([plain.personAccent.value, plain.labelAccent.value]).toEqual([undefined, undefined])

    const { filter } = await mounted('/?person=2&label=8')
    expect(filter.labelAccent.value).toBe('var(--wa-color-green-60)')
    expect(filter.personAccent.value).toBe('var(--wa-color-brand-60)')
    expect(filter.labelItems.value.map(item => item.dot)).toEqual([undefined, 'var(--wa-color-green-60)', 'var(--wa-color-red-60)'])
  })

  it('writes the choice into the address, keeps the rest, and resets both at once', async () => {
    const { filter } = await mounted('/?milestones=all&label=7')
    filter.choosePerson('2')
    await vi.waitFor(() => expect(useRoute().query).toEqual({ milestones: 'all', label: '7', person: '2' }))

    filter.reset()
    await vi.waitFor(() => expect(useRoute().query).toEqual({ milestones: 'all' }))
  })
})
