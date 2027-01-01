import { mockNuxtImport, mountSuspended } from '@nuxt/test-utils/runtime'
import { beforeAll, beforeEach, describe, expect, it, vi } from 'vitest'
import AgentCreateDialog from '~/components/agent/CreateDialog.vue'
import PasswordConfirmField from '~/components/PasswordConfirmField.vue'
import { stubBackend } from './support/backend'
import { installElementInternals } from './support/element-internals'

/** The dialog «Agent anlegen» (Auftrag 78 A, docs/ux-agenten.md 11): one form, the password inside the dialog. */
const { createAgent, backend } = vi.hoisted(() => ({ createAgent: vi.fn(), backend: vi.fn() }))

vi.mock('@vue/apollo-composable', () => ({
  useQuery: () => ({ result: { value: undefined }, loading: { value: false }, refetch: vi.fn() }),
  useMutation: () => ({ mutate: createAgent })
}))
mockNuxtImport('useViewer', () => () => ({ can: () => true }))

installElementInternals()

const coder = { id: '1', key: 'coder', name: 'Coder', roleLabel: 'Coder', description: 'Setzt Aufträge um.', instructions: null, defaultModel: 'opus', isBuiltin: true, isModified: false, agentCount: 0, sort: 1 }
const ux = { id: '2', key: 'ux', name: 'UX/UI', roleLabel: 'UX', description: 'Entwirft.', instructions: null, defaultModel: 'sonnet', isBuiltin: true, isModified: false, agentCount: 0, sort: 2 }
const agents = [{ id: '3', name: 'Bob' }]
const projects = [{ id: '1', name: 'Alpha' }, { id: '2', name: 'Beta' }]
const base = { open: true, templates: [coder, ux], agents: agents as never, models: ['sonnet', 'opus', 'haiku'], projects }

beforeAll(async () => {
  await useNuxtApp().$i18n.setLocale('de')
})

beforeEach(() => {
  createAgent.mockReset().mockResolvedValue({ data: { createAgent: { id: '9', name: 'Kim', agent: { id: '9', slug: 'kim', newToken: null } } } })
  backend.mockReset().mockImplementation(async (url: string) => (url === '/user/confirmed-password-status' ? { confirmed: true } : {}))
  stubBackend(backend)
})

type Dialog = Awaited<ReturnType<typeof mountSuspended<typeof AgentCreateDialog>>>
const state = (dialog: Dialog) => (dialog.vm as unknown as { state: { templateId: string, name: string, projectIds: string[], defaultModel: string, createToken: boolean } }).state

describe('agent create dialog', () => {
  it('has template, name, projects, model and the access switch, and no preview of the identifier', async () => {
    const dialog = await mountSuspended(AgentCreateDialog, { props: base as never })
    const labels = dialog.findAllComponents({ name: 'FormInput' }).map(field => field.props('label'))

    expect(labels).toContain('Name')
    expect(dialog.text()).toContain('Projekte')
    expect(dialog.text()).toContain('Zugang gleich hier erzeugen')
    expect(dialog.text()).not.toContain('agent.invalid')
    expect(state(dialog).createToken).toBe(false)
  })

  it('takes the model of the template, and the first model without a template', async () => {
    const dialog = await mountSuspended(AgentCreateDialog, { props: { ...base, open: false } as never })

    await dialog.setProps({ open: true, template: coder } as never)
    expect(state(dialog).defaultModel).toBe('opus')
    expect(state(dialog).templateId).toBe('1')

    await dialog.setProps({ open: false, template: null } as never)
    await dialog.setProps({ open: true } as never)
    expect(state(dialog).defaultModel).toBe('sonnet')
  })

  it('shows the template as text with «Ändern» when it was chosen on a card', async () => {
    const dialog = await mountSuspended(AgentCreateDialog, { props: { ...base, template: coder } as never })

    expect(dialog.find('.create-template').text()).toContain('Vorlage: Coder')
    expect(dialog.findAllComponents({ name: 'FormSelect' }).some(select => select.props('label') === 'Vorlage')).toBe(false)
  })

  it('ticks the project from the link of the member page', async () => {
    const dialog = await mountSuspended(AgentCreateDialog, { props: { ...base, open: false, projectIds: ['2'] } as never })

    await dialog.setProps({ open: true } as never)
    expect(state(dialog).projectIds).toEqual(['2'])
  })

  it('warns, but does not forbid, when an agent of that name exists', async () => {
    const dialog = await mountSuspended(AgentCreateDialog, { props: base as never })

    state(dialog).name = 'bob'
    await nextTick()

    expect(dialog.find('.create-warning').text()).toContain('Es gibt schon einen Agenten «bob».')
  })

  it('creates the agent with the name trimmed and reports it, without a prompt when the password was confirmed a moment ago', async () => {
    const dialog = await mountSuspended(AgentCreateDialog, { props: { ...base, template: coder } as never })

    Object.assign(state(dialog), { name: ' Kim ', projectIds: ['1'] })
    await dialog.find('form').trigger('submit')

    await vi.waitFor(() => expect(dialog.emitted('created')).toEqual([[{ id: '9', name: 'Kim' }]]))
    expect(createAgent).toHaveBeenCalledWith({ input: { name: 'Kim', templateId: '1', defaultModel: 'opus', projectIds: ['1'], createToken: false } })
    expect(dialog.emitted('close')).toHaveLength(1)
  })

  it('asks for the password in a field of the dialog and creates nothing when it is cancelled', async () => {
    backend.mockImplementation(async (url: string) => (url === '/user/confirmed-password-status' ? { confirmed: false } : {}))
    const dialog = await mountSuspended(AgentCreateDialog, { props: base as never })

    state(dialog).name = 'Kim'
    await dialog.find('form').trigger('submit')
    await vi.waitFor(() => expect(dialog.find('.password-confirm').exists()).toBe(true))

    expect(createAgent).not.toHaveBeenCalled()
    dialog.findComponent(PasswordConfirmField).vm.$props.step.cancel()
    await nextTick()

    expect(dialog.find('.password-confirm').exists()).toBe(false)
    expect(dialog.emitted('created')).toBeUndefined()
  })

  it('shows the token once and stays open until it is stored', async () => {
    createAgent.mockResolvedValue({ data: { createAgent: { id: '9', name: 'Kim', agent: { id: '9', slug: 'kim', newToken: { plainTextToken: '7|geheim', token: { id: '5', name: 'MOLLOPLANER_KIM_TOKEN' } } } } } })
    const dialog = await mountSuspended(AgentCreateDialog, { props: base as never })

    Object.assign(state(dialog), { name: 'Kim', createToken: true })
    await dialog.find('form').trigger('submit')

    await vi.waitFor(() => expect(dialog.text()).toContain('Wird nicht mehr angezeigt.'))
    expect(dialog.emitted('created')).toHaveLength(1)
    expect(dialog.emitted('close')).toBeUndefined()

    // Auftrag 145: the guide for storing the token, with the variable and the identifier, without the token.
    const guide = dialog.find('[data-help="agent.storeToken"]')
    expect(guide.text()).toContain('mollo-planer agent setup kim')
    expect(guide.text()).toContain('pass insert MOLLOPLANER_KIM_TOKEN')
    expect(guide.html()).not.toContain('7|geheim')

    await dialog.findAll('wa-button').find(button => button.text() === 'Abgelegt')!.trigger('click')
    expect(dialog.emitted('close')).toHaveLength(1)
  })
})
