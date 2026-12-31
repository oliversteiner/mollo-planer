import type { IconEntry } from '~/utils/icon-search'

/**
 * Which icons the app shows: Font Awesome Free (in every build) or Font Awesome Pro (files the operator has put on the
 * server under /icons-pro/<version>/, Auftrag 160). An admin chooses for the whole installation; the login page needs the
 * choice too, so it comes from the public endpoint /status.
 *
 * The set shown last is remembered in the browser, so a reload does not start in the other style. Pro is shown only
 * while its files answer: without them the app falls back to Free, whatever is chosen.
 */
export type IconSetName = 'free' | 'pro'

const STORED_SET = 'icon-set'
const STORED_CHECK = 'icon-set-checked'

/** /status is rate limited per address, so a browser asks at most once a minute. */
const CHECK_INTERVAL = 60_000

function read(key: string): string | null {
  try {
    return localStorage.getItem(key)
  } catch {
    return null
  }
}

function write(key: string, value: string): void {
  try {
    localStorage.setItem(key, value)
  } catch {
    // Not stored (private mode): the next start begins with Free and asks again.
  }
}

/** Counts the choices, so an answer that arrives late does not undo a newer choice. */
let latest = 0

export function useIconSet() {
  const config = useRuntimeConfig()
  const apiBase = useApiBase()
  const active = useState<IconSetName>('iconSet', () => read(STORED_SET) === 'pro' ? 'pro' : 'free')
  /** Are the Pro files on this server? null while nobody has looked. */
  const proAvailable = useState<boolean | null>('iconProAvailable', () => null)
  const catalog = useState<IconEntry[] | null>('iconCatalog', () => null)

  const base = computed(() => active.value === 'pro'
    ? iconBaseUrl(config.app.baseURL, config.public.iconProVersion, 'icons-pro')
    : iconBaseUrl(config.app.baseURL, config.public.iconVersion))

  /** Registers the libraries for the active set; icons on the page are drawn again (registerIconLibrary does that). */
  function register(): void {
    if (active.value === 'pro') {
      registerAppIcons(base.value, config.public.iconProStyle)
    } else {
      registerAppIcons(base.value, config.public.iconStyle, freeIconNames)
    }
  }

  function show(set: IconSetName): void {
    write(STORED_SET, set)

    if (active.value !== set) {
      active.value = set
      catalog.value = null
      register()
    }
  }

  /** One request: the catalogue answers and names the expected version (a server may answer a missing file with a page). */
  async function checkPro(): Promise<boolean> {
    const url = `${iconBaseUrl(config.app.baseURL, config.public.iconProVersion, 'icons-pro')}catalog.json`

    try {
      // no-cache: the browser asks the server whether its copy is still there, instead of trusting it for a month.
      const body = await $fetch<{ version?: string } | string>(url, { cache: 'no-cache', timeout: 8000, retry: 0 })
      proAvailable.value = typeof body === 'object' && body?.version === config.public.iconProVersion
    } catch {
      proAvailable.value = false
    }

    return proAvailable.value
  }

  /** Shows the chosen set, or Free when the Pro files are missing. */
  async function choose(set: IconSetName): Promise<void> {
    const mine = ++latest
    const possible = set === 'free' || await checkPro()

    if (mine === latest) {
      show(possible ? set : 'free')
    }
  }

  /** At the start of the app: what has the installation chosen? Without an answer everything stays as it is. */
  async function refresh(): Promise<void> {
    // Pro was registered because of the last visit. Look first whether its files are still there, whatever /status says:
    // otherwise the page would stay without icons.
    if (active.value === 'pro') {
      await choose('pro')
    }

    if (Date.now() - Number(read(STORED_CHECK) ?? 0) < CHECK_INTERVAL) {
      return
    }
    const mine = latest

    try {
      const { icons } = await $fetch<{ icons?: string | null }>(`${apiBase}/status`, { timeout: 8000, retry: 0 })

      if (mine === latest && (icons === 'free' || icons === 'pro')) {
        write(STORED_CHECK, String(Date.now()))
        if (icons !== active.value) {
          await choose(icons)
        }
      }
    } catch {
      // The backend does not answer: keep the icons of the last visit.
    }
  }

  return { active: readonly(active), proAvailable: readonly(proAvailable), base, register, checkPro, choose, refresh }
}
