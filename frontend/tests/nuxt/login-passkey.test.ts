import { mockNuxtImport, mountSuspended } from '@nuxt/test-utils/runtime'
import { FetchError } from 'ofetch'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import LoginPage from '~/pages/login.vue'
import { installElementInternals } from './support/element-internals'

/** The login with a passkey says why it did not work (Auftrag 111: a deactivated account is refused). */
const { login, add, proceed } = vi.hoisted(() => ({ login: vi.fn(), add: vi.fn(), proceed: vi.fn() }))

vi.mock('@simplewebauthn/browser', () => ({ browserSupportsWebAuthn: () => true, startAuthentication: vi.fn(), startRegistration: vi.fn() }))
mockNuxtImport('useSecurity', () => () => ({ loginWithPasskey: login }))
mockNuxtImport('useToast', () => () => ({ add }))
mockNuxtImport('useAccountFlow', () => () => ({ proceed }))

installElementInternals()

async function byPasskey() {
  const page = await mountSuspended(LoginPage)
  await page.findAll('wa-button').find(button => button.text().includes('Mit Passkey anmelden'))!.trigger('click')

  return page
}

describe('login with a passkey', () => {
  beforeEach(async () => {
    await useNuxtApp().$i18n.setLocale('de')
    vi.clearAllMocks()
  })

  it('shows the refusal of the server', async () => {
    const refusal = new FetchError('422')
    Object.assign(refusal, { status: 422, data: { message: 'x', errors: { email: ['Diese Zugangsdaten stimmen nicht.'] } } })
    login.mockRejectedValue(refusal)
    const page = await byPasskey()

    await vi.waitFor(() => expect(page.html()).toContain('Diese Zugangsdaten stimmen nicht.'))
    expect(add).not.toHaveBeenCalled()
  })

  it('says that the person cancelled', async () => {
    login.mockRejectedValue(Object.assign(new Error('x'), { name: 'NotAllowedError' }))
    await byPasskey()

    await vi.waitFor(() => expect(add).toHaveBeenCalledWith(expect.objectContaining({ color: 'warning' })))
  })
})
