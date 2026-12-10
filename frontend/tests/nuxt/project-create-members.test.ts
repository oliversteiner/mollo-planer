import { mockNuxtImport, mountSuspended } from '@nuxt/test-utils/runtime'
import { beforeAll, describe, expect, it, vi } from 'vitest'
import { ref } from 'vue'
import CreateModal from '~/components/project/CreateModal.vue'
import { installElementInternals } from './support/element-internals'

const { roles, candidates } = vi.hoisted(() => ({
  roles: [
    { id: '1', key: 'owner', scope: 'PROJECT', isDefault: false, names: { de: 'Owner', en: 'Owner' }, rights: ['PROJECT_DELETE', 'OWNER_MANAGE'] },
    { id: '2', key: 'member', scope: 'PROJECT', isDefault: true, names: { de: 'Mitglied', en: 'Member' }, rights: [] },
    { id: '3', key: 'agent', scope: 'PROJECT', isDefault: false, names: { de: 'Agent', en: 'Agent' }, rights: [] }
  ],
  candidates: [
    { id: '5', name: 'Ben Müller', avatarUrl: null, isMember: false, isAgent: false },
    { id: '6', name: 'Claude', avatarUrl: null, isMember: false, isAgent: true }
  ]
}))

vi.mock('@vue/apollo-composable', () => ({
  useQuery: (document: { definitions?: { name?: { value: string } }[] }) => {
    const name = document?.definitions?.[0]?.name?.value
    const data = name === 'Roles' ? { roles } : name === 'AppSettings' ? { appSettings: { projectCreatorRole: { key: 'owner', names: { de: 'Owner', en: 'Owner' } } } } : name === 'Templates' ? { templates: [] } : { memberCandidates: candidates }

    return { result: ref(data), loading: ref(false), refetch: vi.fn() }
  },
  useMutation: () => ({ mutate: vi.fn() }),
  useApolloClient: () => ({ resolveClient: () => ({ readQuery: () => null, query: async () => ({ data: null }), refetchQueries: async () => [] }) })
}))
mockNuxtImport('useViewer', () => () => ({ viewer: ref({ id: '1', name: 'Anna', avatarUrl: null }), load: vi.fn(), logout: vi.fn(), can: () => true, pendingEmail: ref(null) }))

installElementInternals()

beforeAll(async () => {
  await useNuxtApp().$i18n.setLocale('de')
})

/** «Neues Projekt» follows the same rule as «Projekt › Mitglieder» for the role Agent (Auftrag 89). */
async function mountCreate() {
  const modal = await mountSuspended(CreateModal, { props: { open: true } })
  const newRole = () => modal.findAllComponents({ name: 'FormSelect' }).find(select => select.props('label') === 'Projektrolle')!
  const labels = () => (newRole().props('items') as { label: string }[]).map(item => item.label)
  const choose = async (userId: string) => {
    modal.findComponent({ name: 'FormPersonSelect' }).vm.$emit('update:modelValue', userId)
    await nextTick()
  }

  return { modal, newRole, labels, choose }
}

describe('Neues Projekt: the role Agent (Auftrag 89)', () => {
  it('offers no role Agent for a person', async () => {
    const { newRole, labels, choose } = await mountCreate()

    await choose('5')

    expect(labels()).toEqual(['Owner', 'Mitglied'])
    expect(newRole().props('disabled')).toBe(false)
  })

  it('shows no hint for a person', async () => {
    const { modal, choose } = await mountCreate()

    await choose('5')

    expect(modal.find('.member-add-hint').exists()).toBe(false)
  })

  it('fixes the role Agent for an agent and says why', async () => {
    const { modal, newRole, labels, choose } = await mountCreate()

    await choose('6')

    expect(labels()).toEqual(['Agent'])
    expect(newRole().props('modelValue')).toBe('agent')
    expect(newRole().props('disabled')).toBe(true)
    // The hint is not at the role field (it would push it off the line of the person) but under the whole row.
    expect(newRole().props('hint')).toBeUndefined()
    const hint = modal.find('.member-add-hint')
    expect(hint.text()).toBe('Agenten haben immer die Rolle Agent.')
    expect(modal.find('.create-members-add').element).toBe(hint.element.parentElement)
    expect(modal.findComponent({ name: 'FormPersonSelect' }).element.parentElement).toBe(hint.element.parentElement)
    expect(newRole().element.parentElement).toBe(hint.element.parentElement)
  })

  it('adds the agent to the list with the role Agent, fixed, and a person with a role other than Agent', async () => {
    const { modal, choose } = await mountCreate()

    await choose('6')
    await modal.findAll('wa-button').find(button => button.text().includes('Hinzufügen'))!.trigger('click')
    await choose('5')
    await modal.findAll('wa-button').find(button => button.text().includes('Hinzufügen'))!.trigger('click')
    await nextTick()

    const rows = modal.findAll('.create-member').slice(1)
    const rowRoles = modal.findAllComponents({ name: 'FormSelect' }).filter(select => String(select.props('label')).startsWith('Projektrolle von'))

    expect(rows).toHaveLength(2)
    expect(rowRoles[0]!.props('modelValue')).toBe('agent')
    expect(rowRoles[0]!.props('disabled')).toBe(true)
    expect(rowRoles[1]!.props('modelValue')).toBe('member')
    expect((rowRoles[1]!.props('items') as { value: string }[]).map(item => item.value)).not.toContain('agent')
  })
})
