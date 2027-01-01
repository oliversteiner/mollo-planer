import { mockNuxtImport, mountSuspended } from '@nuxt/test-utils/runtime'
import { getIconLibrary } from '@web.awesome.me/webawesome-pro/dist/components/icon/library.js'
import { flushPromises } from '@vue/test-utils'
import { beforeEach, describe, expect, it } from 'vitest'
import ItemIcon from '~/components/ItemIcon.vue'

/** What the servers answer: the choice of the installation, and the catalogue of the Pro icons (undefined: 404). */
let chosen: string | null | Error = 'free'
let catalogue: unknown
const asked: string[] = []

mockNuxtImport('$fetch', () => async (address: string) => {
  asked.push(address)
  if (address.endsWith('/status')) {
    if (chosen instanceof Error) throw chosen
    return { icons: chosen }
  }
  if (catalogue === undefined) throw new Error('404')
  return catalogue
})

const url = async (name: string) => await getIconLibrary('default')!.resolver(name, 'classic', 'solid', false)

beforeEach(async () => {
  asked.length = 0
  chosen = 'free'
  catalogue = undefined
  await useIconSet().choose('free')
  localStorage.clear()
  asked.length = 0
})

describe('the icons of the installation (Auftrag 160)', () => {
  it('shows Pro when it is chosen and its files are there, and remembers it for the next start', async () => {
    const { proVersion, pro } = paths()
    chosen = 'pro'
    catalogue = { version: proVersion, icons: [] }
    await useIconSet().refresh()

    expect(useIconSet().active.value).toBe('pro')
    expect(await url('rocket')).toBe(`${pro}rocket.svg`)
    expect(localStorage.getItem('icon-set')).toBe('pro')
  })

  it('falls back to Free when the files are missing, have another version or a page is answered instead', async () => {
    chosen = 'pro'

    for (const answer of [undefined, { version: '1.0.0', icons: [] }, '<!DOCTYPE html>']) {
      localStorage.clear()
      catalogue = answer
      await useIconSet().refresh()

      expect(useIconSet().active.value).toBe('free')
      expect(useIconSet().proAvailable.value).toBe(false)
      expect(await url('rocket')).toBe(`${paths().free}rocket.svg`)
    }
  })

  it('goes back to Free when the Pro folder has gone since the last visit', async () => {
    catalogue = { version: paths().proVersion, icons: [] }
    await useIconSet().choose('pro')
    expect(useIconSet().active.value).toBe('pro')

    chosen = 'pro'
    catalogue = undefined
    await useIconSet().refresh()

    expect(useIconSet().active.value).toBe('free')
    expect(localStorage.getItem('icon-set')).toBe('free')
  })

  it('leaves Pro without its files also when the backend was asked a moment ago or does not answer', async () => {
    for (const answer of ['pro', new Error('503')]) {
      catalogue = { version: paths().proVersion, icons: [] }
      await useIconSet().choose('pro')
      expect(useIconSet().active.value).toBe('pro')

      localStorage.setItem('icon-set-checked', String(Date.now()))
      chosen = answer
      catalogue = undefined
      await useIconSet().refresh()
      expect(useIconSet().active.value).toBe('free')
    }
  })

  it('keeps what it shows when the backend does not answer or does not know', async () => {
    catalogue = { version: paths().proVersion, icons: [] }
    await useIconSet().choose('pro')

    for (const answer of [new Error('503'), null]) {
      chosen = answer
      await useIconSet().refresh()
      expect(useIconSet().active.value).toBe('pro')
    }
  })

  it('asks the backend at most once a minute', async () => {
    await useIconSet().refresh()
    await useIconSet().refresh()

    expect(asked.filter(address => address.endsWith('/status'))).toHaveLength(1)
  })

  it('uses the names of Free only with Free', async () => {
    const { proVersion, pro, free } = paths()
    expect(await url('message-bot')).toBe(`${free}robot.svg`)
    // A name like a property of every object is no replacement.
    expect(await url('constructor')).toBe(`${free}constructor.svg`)

    catalogue = { version: proVersion, icons: [] }
    await useIconSet().choose('pro')
    expect(await url('message-bot')).toBe(`${pro}message-bot.svg`)
  })

  it('drops the catalogue of the picker with the set', async () => {
    useState('iconCatalog').value = [['rocket', 'Rocket', '']]
    catalogue = { version: paths().proVersion, icons: [] }
    await useIconSet().choose('pro')

    expect(useState('iconCatalog').value).toBeNull()
    expect(useIconSet().base.value).toContain('icons-pro/')
  })

  it('shows the fallback for a chosen name the set does not have, and tries the name again with the other set', async () => {
    const view = await mountSuspended(ItemIcon, { props: { name: 'person-running-fast', fallback: 'flag' } })
    const shown = () => (view.element as unknown as { name: string }).name
    expect(shown()).toBe('person-running-fast')

    await view.trigger('wa-error')
    expect(shown()).toBe('flag')

    catalogue = { version: paths().proVersion, icons: [] }
    await useIconSet().choose('pro')
    await flushPromises()
    expect(shown()).toBe('person-running-fast')
  })
})

function paths() {
  const config = useRuntimeConfig()

  return {
    proVersion: config.public.iconProVersion,
    pro: `${config.app.baseURL}icons-pro/${config.public.iconProVersion}/${config.public.iconProStyle}/`,
    free: `${config.app.baseURL}icons/${config.public.iconVersion}/${config.public.iconStyle}/`
  }
}
