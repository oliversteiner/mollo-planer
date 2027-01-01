import { mockNuxtImport, mountSuspended } from '@nuxt/test-utils/runtime'
import { beforeAll, beforeEach, describe, expect, it, vi } from 'vitest'
import { ref } from 'vue'
import ActionMenu, { type ActionMenuItem } from '~/components/ActionMenu.vue'
import ConfirmModal from '~/components/ConfirmModal.vue'
import PasswordConfirmField from '~/components/PasswordConfirmField.vue'
import AdminUsersPage from '~/pages/admin/users.vue'
import { stubBackend } from './support/backend'
import { installElementInternals } from './support/element-internals'

/** Deactivating a person (Auftrag 111): own group, menu, the password as a step of the same dialog (R11). */
const { deactivate, reactivate, users, backend } = vi.hoisted(() => {
  const person = (id: string, name: string, more: object = {}) => ({
    id, name, email: `${id}@example.ch`, approved: true, isActive: true, deactivatedAt: null, createdAt: '2026-11-01T10:00:00Z', avatarUrl: null,
    isAgent: false, twoFactorConfirmed: true, hasPasskey: false, role: { key: 'mitglied', isDefault: true, names: { de: 'Mitglied', en: 'Member' } }, ...more
  })

  return {
    deactivate: vi.fn(),
    reactivate: vi.fn(),
    backend: vi.fn(),
    users: [
      person('1', 'Anna Ich'),
      person('2', 'Ben Müller'),
      person('3', 'Cara Früher', { isActive: false, deactivatedAt: '2026-12-20T10:00:00Z' }),
      person('4', 'Dario Wartet', { approved: false }),
      person('5', 'Robo', { isAgent: true, isActive: false })
    ]
  }
})

vi.mock('@vue/apollo-composable', () => ({
  useQuery: () => ({ result: ref({ users }), loading: ref(false), refetch: vi.fn() }),
  useMutation: (document: { definitions: { name?: { value: string } }[] }) => ({
    mutate: { DeactivateUser: deactivate, ReactivateUser: reactivate }[document.definitions[0]?.name?.value ?? ''] ?? vi.fn()
  })
}))
mockNuxtImport('useViewer', () => () => ({ viewer: ref({ id: '1', email: 'anna@example.ch' }), load: vi.fn(), logout: vi.fn(), can: () => true, pendingEmail: ref(null) }))

installElementInternals()

beforeAll(async () => {
  await useNuxtApp().$i18n.setLocale('de')
})

beforeEach(() => {
  deactivate.mockReset().mockResolvedValue({ data: {} })
  reactivate.mockReset().mockResolvedValue({ data: {} })
  backend.mockReset().mockResolvedValue({ confirmed: true })
  stubBackend(backend)
})

type Page = Awaited<ReturnType<typeof mountSuspended<typeof AdminUsersPage>>>

function menuOf(page: Page, name: string): ActionMenuItem[] {
  const menu = page.findAllComponents(ActionMenu).find(entry => entry.props('label') === `Aktionen für ${name}`)

  return (menu!.props('items') as ActionMenuItem[][]).flat()
}

async function choose(page: Page, name: string, label: string) {
  menuOf(page, name).find(item => item.label === label)!.onSelect!()
  await vi.waitFor(() => expect(page.findComponent(ConfirmModal).props('open')).toBe(true))

  return page.findComponent(ConfirmModal)
}

describe('admin users: deactivate and reactivate', () => {
  it('lists deactivated people in their own group with the count, the mark and the date', async () => {
    const page = await mountSuspended(AdminUsersPage)
    const group = page.find('wa-details')

    expect(page.find('.users-section h2').text()).toBe('Benutzer, 2')
    expect(group.find('[slot="summary"]').text()).toBe('Deaktiviert, 1')
    expect(group.findAll('.users-row')).toHaveLength(1)
    expect(group.find('.users-row').text()).toContain('Cara Früher')
    expect(group.find('.users-row wa-badge').text()).toBe('Deaktiviert')
    expect(group.find('.users-since').text()).toContain('2026')
  })

  it('offers each person the fitting entry and nothing for the own account', async () => {
    const page = await mountSuspended(AdminUsersPage)
    const labels = (name: string) => menuOf(page, name).map(item => item.label)

    expect(labels('Ben Müller')).toContain('Deaktivieren')
    expect(labels('Ben Müller')).not.toContain('Reaktivieren')
    expect(labels('Cara Früher')).toContain('Reaktivieren')
    expect(labels('Cara Früher')).not.toContain('Deaktivieren')
    expect(labels('Anna Ich')).not.toContain('Deaktivieren')
  })

  it('asks for the password in the same dialog and goes on with it', async () => {
    backend.mockImplementation(async (url: string) => url.includes('status') ? { confirmed: false } : {})
    const page = await mountSuspended(AdminUsersPage)
    const dialog = await choose(page, 'Ben Müller', 'Deaktivieren')

    expect(dialog.props('title')).toBe('Ben Müller deaktivieren?')
    expect(dialog.props('description')).toContain('Anmeldung und Zugänge enden sofort.')
    expect(dialog.attributes('data-help')).toBe('admin.user.deactivate')

    await dialog.findAll('wa-button').find(button => button.text() === 'Deaktivieren')!.trigger('click')
    const field = dialog.findComponent(PasswordConfirmField)
    await vi.waitFor(() => expect(field.props('step').waiting).toBe(true))
    expect(deactivate).not.toHaveBeenCalled()

    field.props('step').setPassword('geheim')
    await field.props('step').submit()

    expect(deactivate).toHaveBeenCalledWith({ userId: '2' })
    await vi.waitFor(() => expect(page.findComponent(ConfirmModal).props('open')).toBe(false))
  })

  it('reactivates, and a refusal leaves the dialog open', async () => {
    reactivate.mockRejectedValueOnce(new Error('refused'))
    const page = await mountSuspended(AdminUsersPage)
    const dialog = await choose(page, 'Cara Früher', 'Reaktivieren')
    const button = () => dialog.findAll('wa-button').find(entry => entry.text() === 'Reaktivieren')!

    await button().trigger('click')
    await vi.waitFor(() => expect(reactivate).toHaveBeenCalledTimes(1))
    expect(page.findComponent(ConfirmModal).props('open')).toBe(true)

    await vi.waitFor(() => expect(dialog.findComponent(PasswordConfirmField).props('step').working).toBe(false))
    await button().trigger('click')
    await vi.waitFor(() => expect(page.findComponent(ConfirmModal).props('open')).toBe(false))
    expect(reactivate).toHaveBeenLastCalledWith({ userId: '3' })
  })
})
