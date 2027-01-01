import { mockNuxtImport, mountSuspended } from '@nuxt/test-utils/runtime'
import { beforeAll, beforeEach, describe, expect, it, vi } from 'vitest'
import AgentAccessSection from '~/components/agent/AccessSection.vue'
import ConfirmModal from '~/components/ConfirmModal.vue'
import PasswordConfirmField from '~/components/PasswordConfirmField.vue'
import { stubBackend } from './support/backend'
import { installElementInternals } from './support/element-internals'

/**
 * The section «Zugänge» on the page of an agent (Auftrag 78, docs/ux-agenten.md 7.4): the accesses of the former dialog
 * «Zugang für …» (Auftrag 52, 55, 58) in a section of the page. Questions and the password stay in the section (R11).
 */
const { createAgentToken, revokeAgentToken, backend } = vi.hoisted(() => ({
  createAgentToken: vi.fn(),
  revokeAgentToken: vi.fn(),
  backend: vi.fn()
}))

vi.mock('@vue/apollo-composable', () => ({
  useQuery: () => ({ result: { value: undefined }, loading: { value: false }, refetch: vi.fn() }),
  useMutation: (document: { definitions?: { name?: { value: string } }[] }) => {
    const name = document?.definitions?.[0]?.name?.value

    return { mutate: { CreateAgentToken: createAgentToken, RevokeAgentToken: revokeAgentToken }[name ?? ''] ?? vi.fn() }
  }
}))
mockNuxtImport('useViewer', () => () => ({ can: () => true }))

installElementInternals()

const claude = {
  id: '3',
  name: 'Claude',
  slug: 'claude',
  apiTokens: [{ id: '11', name: 'Claude Server', createdAt: '2026-11-03T10:00:00Z', lastUsedAt: null, expiresAt: '2099-02-01T10:00:00Z' }]
}
const neu = { id: '4', name: 'Neu Agent', slug: 'neu-agent', apiTokens: [] }

beforeAll(async () => {
  await useNuxtApp().$i18n.setLocale('de')
})

beforeEach(() => {
  createAgentToken.mockReset().mockResolvedValue({ data: { createAgentToken: { plainTextToken: '7|geheim', token: { id: '12', name: 'Neu' } } } })
  revokeAgentToken.mockReset().mockResolvedValue({ data: { revokeAgentToken: { id: '11' } } })
  backend.mockReset().mockImplementation(async (url: string) => (url === '/user/confirmed-password-status' ? { confirmed: true } : {}))
  stubBackend(backend)
})

async function open(agent: typeof claude | typeof neu = claude) {
  const section = await mountSuspended(AgentAccessSection, { props: { agent: agent as never } })

  return { section, vm: section.vm as unknown as { accessName: string, created: string | null, createAccess: () => Promise<void> } }
}

/** The field «Name des Zugangs» (the other fields are the address of the server and the token). */
const nameField = (section: Awaited<ReturnType<typeof open>>['section']) => section.findAllComponents({ name: 'FormInput' }).find(field => field.props('label') === 'Name des Zugangs')!
const needPassword = () => backend.mockImplementation(async (url: string) => (url === '/user/confirmed-password-status' ? { confirmed: false } : {}))

describe('agent page: section «Zugänge»', () => {
  it('says what the launch command does, lists the accesses and shows the address of the server', async () => {
    const { section } = await open()

    expect(section.find('h2').text()).toBe('Zugänge')
    expect(section.find('.access-intro').text()).toContain('Startbefehl')
    expect(section.find('.access-name').text()).toBe('Claude Server')
    expect(section.find('.access-copy-field').exists()).toBe(true)
    expect(section.attributes('id')).toBe('zugaenge')
  })

  it('says so when there is no access yet', async () => {
    const { section } = await open(neu)

    expect(section.text()).toContain('Noch kein Zugang.')
  })

  it('suggests the name of the environment variable for the access, and counts up when it exists', async () => {
    const { vm } = await open()
    const { vm: other } = await open(neu)

    expect(vm.accessName).toBe('MOLLOPLANER_CLAUDE_TOKEN')
    expect(other.accessName).toBe('MOLLOPLANER_NEU_AGENT_TOKEN')
  })

  it('makes an access without a prompt when the password was confirmed a moment ago, and shows the token once, in the section', async () => {
    const { section, vm } = await open()

    await vm.createAccess()

    expect(section.findComponent(PasswordConfirmField).find('.password-confirm').exists()).toBe(false)
    expect(createAgentToken).toHaveBeenCalledWith({ userId: '3', name: 'MOLLOPLANER_CLAUDE_TOKEN' })
    expect(vm.created).toBe('7|geheim')
    await vi.waitFor(() => expect(section.text()).toContain('Wird nicht mehr angezeigt.'))

    // The button under the token says what was done: «Abgelegt».
    await section.findAll('wa-button').find(button => button.text() === 'Abgelegt')?.trigger('click')
    await vi.waitFor(() => expect(vm.created).toBeNull())
  })

  it('has the guide for storing the token, before and after the access was made, without the token (Auftrag 145)', async () => {
    const { section, vm } = await open()
    const guides = () => section.findAll('[data-help="agent.storeToken"]')

    expect(guides()).toHaveLength(1)
    expect(guides()[0]!.text()).toContain('mollo-planer agent setup claude')
    expect(guides()[0]!.text()).toContain('-s MOLLOPLANER_CLAUDE_TOKEN -w')

    nameField(section).vm.$emit('update:modelValue', 'Mein Laptop')
    await vm.createAccess()
    await vi.waitFor(() => expect(section.text()).toContain('Wird nicht mehr angezeigt.'))

    // Only one, below the token; a name that is no variable name is replaced; the token is in no command.
    expect(guides()).toHaveLength(1)
    expect(guides()[0]!.text()).toContain('-s MOLLOPLANER_CLAUDE_TOKEN -w')
    expect(guides()[0]!.text()).not.toContain('Mein Laptop')
    expect(guides()[0]!.html()).not.toContain('7|geheim')
  })

  it('does not name an existing access in the commands when the typed name is no variable name (Auftrag 145)', async () => {
    const { section } = await open({ ...claude, apiTokens: [{ ...claude.apiTokens[0]!, name: 'MOLLOPLANER_CLAUDE_TOKEN' }] })

    nameField(section).vm.$emit('update:modelValue', 'Mein Laptop')

    await vi.waitFor(() => expect(section.find('[data-help="agent.storeToken"]').text()).toContain('-s MOLLOPLANER_CLAUDE_TOKEN_02 -w'))
  })

  it('takes the name the person typed, trimmed', async () => {
    const { section, vm } = await open()

    nameField(section).vm.$emit('update:modelValue', ' Mein Laptop ')
    await vm.createAccess()

    expect(createAgentToken).toHaveBeenCalledWith({ userId: '3', name: 'Mein Laptop' })
  })

  it('refuses an empty name at the field and sends nothing', async () => {
    const { section, vm } = await open()

    nameField(section).vm.$emit('update:modelValue', '   ')
    await vm.createAccess()

    expect(createAgentToken).not.toHaveBeenCalled()
    expect(section.text()).toContain('Name fehlt.')
  })

  it('asks for the password in a field of the section when the confirmation is old, then goes on without another click', async () => {
    needPassword()
    const { section, vm } = await open()

    await vm.createAccess()
    await vi.waitFor(() => expect(section.find('.password-confirm').exists()).toBe(true))

    expect(createAgentToken).not.toHaveBeenCalled()
    expect(section.findAll('wa-dialog')).toHaveLength(0)

    section.findComponent(PasswordConfirmField).vm.$props.step.setPassword('geheim')
    await section.findComponent(PasswordConfirmField).vm.$props.step.submit()

    expect(backend).toHaveBeenCalledWith('/user/confirm-password', { method: 'POST', body: { password: 'geheim' } })
    expect(createAgentToken).toHaveBeenCalledOnce()
    expect(vm.created).toBe('7|geheim')
  })

  it('makes nothing when the password field is cancelled, and keeps what was typed', async () => {
    needPassword()
    const { section, vm } = await open()

    nameField(section).vm.$emit('update:modelValue', 'Mein Laptop')
    await vm.createAccess()
    await vi.waitFor(() => expect(section.find('.password-confirm').exists()).toBe(true))
    section.findComponent(PasswordConfirmField).vm.$props.step.cancel()
    await nextTick()

    expect(section.find('.password-confirm').exists()).toBe(false)
    expect(createAgentToken).not.toHaveBeenCalled()
    expect(vm.created).toBeNull()
    expect(vm.accessName).toBe('Mein Laptop')
  })

  it('asks again in the section when the server says the confirmation ran out meanwhile', async () => {
    createAgentToken.mockRejectedValueOnce({ graphQLErrors: [{ message: 'x', extensions: { category: 'validation', validation: { password: ['Bitte bestätige zuerst dein Passwort.'] } } }] })
    const { section, vm } = await open()

    await vm.createAccess()
    await vi.waitFor(() => expect(section.find('.password-confirm').exists()).toBe(true))

    expect(vm.created).toBeNull()
  })

  it('asks in the row before an access is revoked, never in a dialog, then revokes it', async () => {
    const { section } = await open()

    await section.find('.access-row wa-button').trigger('click')

    expect(section.findAllComponents(ConfirmModal)).toHaveLength(0)
    const question = section.find('.access-question')

    expect(question.text()).toContain('Zugang «Claude Server» widerrufen?')
    expect(revokeAgentToken).not.toHaveBeenCalled()

    await question.findAll('wa-button').find(button => button.text() === 'Widerrufen')!.trigger('click')
    await vi.waitFor(() => expect(revokeAgentToken).toHaveBeenCalledWith({ userId: '3', tokenId: '11' }))
    await vi.waitFor(() => expect(section.find('.access-question').exists()).toBe(false))
  })

  it('asks for the password in the row when revoking needs it, and revokes nothing before', async () => {
    needPassword()
    const { section } = await open()

    await section.find('.access-row wa-button').trigger('click')
    await section.find('.access-question').findAll('wa-button').find(button => button.text() === 'Widerrufen')!.trigger('click')
    await vi.waitFor(() => expect(section.find('.access-question .password-confirm').exists()).toBe(true))

    expect(revokeAgentToken).not.toHaveBeenCalled()
  })

  it('goes back from the question without revoking', async () => {
    const { section } = await open()

    await section.find('.access-row wa-button').trigger('click')
    await section.find('.access-question').findAll('wa-button').find(button => button.text() === 'Abbrechen')!.trigger('click')

    expect(section.find('.access-question').exists()).toBe(false)
    expect(revokeAgentToken).not.toHaveBeenCalled()
  })

  it('tells the page that a token is on screen, so that leaving asks first', async () => {
    const { section, vm } = await open()

    expect((section.vm as unknown as { showsToken: boolean }).showsToken).toBe(false)
    await vm.createAccess()
    await vi.waitFor(() => expect((section.vm as unknown as { showsToken: boolean }).showsToken).toBe(true))
  })
})
