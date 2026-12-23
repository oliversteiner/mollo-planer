import { mockNuxtImport, mountSuspended } from '@nuxt/test-utils/runtime'
import { beforeAll, beforeEach, describe, expect, it, vi } from 'vitest'
import { ref } from 'vue'
import AgentPage from '~/pages/admin/agents/[id].vue'
import { installElementInternals } from './support/element-internals'

/**
 * Taking a template over saves the persona at once (121 F6): afterwards the agent has a persona, the yellow notice
 * is gone and there is no state «filled but not saved».
 */
const { state, mutate, toastAdd } = vi.hoisted(() => ({
  state: { hasProfile: false },
  mutate: vi.fn(),
  toastAdd: vi.fn()
}))

const agentRef = ref<Record<string, unknown>>({})

function setAgent(): void {
  agentRef.value = {
    id: '9', name: 'Neu Agent', slug: 'neu', identifier: 'a-9', user: { avatarUrl: null }, templateCopiedAt: null, email: 'neu@example.ch', hasProfile: state.hasProfile, roleLabel: state.hasProfile ? 'Entwicklung' : null,
    defaultModel: 'sonnet', instructions: null, startPrompt: null, isActive: true, template: null, projects: [], apiTokens: [], createdAt: '2026-12-01T10:00:00Z'
  }
}

vi.mock('@vue/apollo-composable', () => ({
  useQuery: () => ({
    result: ref({
      get agent() { return agentRef.value },
      agentModels: ['sonnet', 'opus'],
      agentTemplates: [{ id: '5', name: 'Entwicklerin', roleLabel: 'Entwicklung', defaultModel: 'sonnet', instructions: { type: 'doc', content: [] } }],
      projects: []
    }),
    loading: ref(false),
    refetch: vi.fn()
  }),
  useMutation: () => ({ mutate })
}))
mockNuxtImport('useToast', () => () => ({ add: toastAdd }))
mockNuxtImport('useViewer', () => () => ({ viewer: ref({ id: '1' }), load: vi.fn(), logout: vi.fn(), can: () => true, pendingEmail: ref(null) }))

installElementInternals()

beforeAll(async () => {
  await useNuxtApp().$i18n.setLocale('de')
})

beforeEach(() => {
  state.hasProfile = false
  setAgent()
  mutate.mockReset().mockImplementation(async () => {
    state.hasProfile = true
    setAgent()
    return { data: { updateAgentProfile: { id: '9' } } }
  })
  toastAdd.mockReset()
})

describe('agent page: take over a template', () => {
  it('saves the persona with the template and drops the notice', async () => {
    const page = await mountSuspended(AgentPage)

    expect(page.text()).toContain('hat noch keine Persona')

    const apply = page.findAll('wa-button').find(button => button.text() === 'Übernehmen')
    await apply!.trigger('click')
    await vi.waitFor(() => expect(mutate).toHaveBeenCalled())

    const call = mutate.mock.calls[0]![0] as { input: { templateId?: string, roleLabel: string | null } }
    expect(call.input.templateId).toBe('5')
    expect(call.input.roleLabel).toBe('Entwicklung')
    await vi.waitFor(() => expect(page.text()).not.toContain('hat noch keine Persona'))
    expect(toastAdd).toHaveBeenCalledWith(expect.objectContaining({ title: 'Die Vorlage Entwicklerin ist übernommen und gespeichert.', color: 'success' }))
  })

  it('keeps the form filled and the notice when saving fails', async () => {
    mutate.mockReset().mockRejectedValue(new Error('network'))
    const page = await mountSuspended(AgentPage)

    const apply = page.findAll('wa-button').find(button => button.text() === 'Übernehmen')
    await apply!.trigger('click')
    await vi.waitFor(() => expect(mutate).toHaveBeenCalled())

    expect(page.text()).toContain('hat noch keine Persona')
    expect(toastAdd).not.toHaveBeenCalledWith(expect.objectContaining({ color: 'success' }))
  })
})
