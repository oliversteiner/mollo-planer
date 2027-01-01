import { mockNuxtImport, mountSuspended } from '@nuxt/test-utils/runtime'
import { beforeAll, beforeEach, describe, expect, it, vi } from 'vitest'
import { ref } from 'vue'
import AgentBadge from '~/components/AgentBadge.vue'
import AdminUsersPage from '~/pages/admin/users.vue'
import { stubBackend } from './support/backend'
import { installElementInternals } from './support/element-internals'

/**
 * The page of users after Auftrag 78: agents are managed on the page «Agenten», here only a line says how many there
 * are (docs/ux-agenten.md 6.7). The dialogs «Zugang für …» and «Agent anlegen» moved with the agents
 * (agent-access-section.test.ts, agent-create-dialog.test.ts, agent-projects-section.test.ts).
 */
const { users, canAgents, backend } = vi.hoisted(() => ({
  users: [
    { id: '2', name: 'Ben Müller', email: 'ben@example.ch', approved: true, isActive: true, createdAt: '2026-11-01T10:00:00Z', avatarUrl: null, isAgent: false, apiTokens: null, twoFactorConfirmed: true, hasPasskey: false, role: { id: '3', key: 'mitglied', isDefault: true, names: { de: 'Mitglied', en: 'Member' } } },
    { id: '3', name: 'Claude', email: 'claude@example.ch', approved: true, isActive: true, createdAt: '2026-11-02T10:00:00Z', avatarUrl: null, isAgent: true, twoFactorConfirmed: false, hasPasskey: false, role: { id: '3', key: 'mitglied', isDefault: true, names: { de: 'Mitglied', en: 'Member' } }, apiTokens: [] },
    { id: '4', name: 'Neu Agent', email: 'neu@example.ch', approved: true, isActive: true, createdAt: '2026-11-04T10:00:00Z', avatarUrl: null, isAgent: true, twoFactorConfirmed: false, hasPasskey: false, apiTokens: [], role: { id: '3', key: 'mitglied', isDefault: true, names: { de: 'Mitglied', en: 'Member' } } }
  ],
  canAgents: { value: true },
  backend: vi.fn()
}))

vi.mock('@vue/apollo-composable', () => ({
  useQuery: () => ({ result: ref({ users }), loading: ref(false), refetch: vi.fn() }),
  useMutation: () => ({ mutate: vi.fn() })
}))
mockNuxtImport('useViewer', () => () => ({ viewer: ref({ id: '1' }), load: vi.fn(), logout: vi.fn(), can: (right: string) => right !== 'AGENTS_MANAGE' || canAgents.value, pendingEmail: ref(null) }))

installElementInternals()

beforeAll(async () => {
  await useNuxtApp().$i18n.setLocale('de')
})

beforeEach(() => {
  canAgents.value = true
  backend.mockReset().mockResolvedValue({})
  stubBackend(backend)
})

describe('admin users: people only', () => {
  it('lists people in one section with their count and no agent', async () => {
    const page = await mountSuspended(AdminUsersPage)
    const sections = page.findAll('.users-section')

    expect(sections).toHaveLength(1)
    expect(sections[0]!.find('h2').text()).toBe('Benutzer, 1')
    expect(page.findComponent(AgentBadge).exists()).toBe(false)
    expect(page.text()).not.toContain('Claude')
    expect(page.text()).not.toContain('Neu Agent')
  })

  it('has no button «Agent anlegen» and no access button any more', async () => {
    const page = await mountSuspended(AdminUsersPage)

    expect(page.findAll('wa-button').some(button => button.text() === 'Agent anlegen')).toBe(false)
    expect(page.find('.users-access').exists()).toBe(false)
  })

  it('says how many agents there are and links to the page «Agenten»', async () => {
    const page = await mountSuspended(AdminUsersPage)
    const line = page.find('.users-agents')

    expect(line.text()).toBe('2 Agenten verwaltest du unter Agenten.')
    expect(line.find('a').attributes('href')).toBe('/admin/agents')
  })

  it('names the right instead of a link for a person who may not manage agents', async () => {
    canAgents.value = false
    const page = await mountSuspended(AdminUsersPage)
    const line = page.find('.users-agents')

    expect(line.text()).toContain('2 Agenten. Sie verwalten Personen mit dem Recht «Agenten verwalten».')
    expect(line.find('a').exists()).toBe(false)
  })

  it('does not find agents with the search', async () => {
    const page = await mountSuspended(AdminUsersPage)

    ;(page.vm as unknown as { query: string }).query = 'claude'
    await vi.waitFor(() => expect(page.find('.users-section').text()).toContain('Keine Treffer.'))
    expect(page.findAll('.users-row')).toHaveLength(0)
  })

  it('does not offer a reset of the second factor path for agents: only people are listed', async () => {
    const page = await mountSuspended(AdminUsersPage)
    const actions = (page.vm as unknown as { actions: (user: unknown) => { label: string }[][] }).actions

    expect(actions(users[0]).flat().map(item => item.label)).toContain('2FA zurücksetzen')
  })
})
