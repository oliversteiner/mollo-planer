import { chooseZenArea, cleanPath, isContentArea, rememberedArea, type ZenAreaGuide, type ZenAreas } from '../utils/zen-areas'

/** Runs in the setup of a component, so it may use queries. */
export type ZenAreaProvider = () => ZenAreaGuide

interface ZenRegistration {
  areas: ZenAreas
  guide: ZenAreaProvider
}

/** An app that registers nothing: Zen shows the page the person is on. */
const EVERYWHERE: ZenRegistration = {
  areas: { content: [/^\//], fallback: '/' },
  guide: () => ({ allowed: () => true, label: path => path })
}

function holder(): { $zenAreas?: ZenRegistration } {
  return useNuxtApp() as unknown as { $zenAreas?: ZenRegistration }
}

/** Registers the content areas of the app with what they are called and who may see them, in a plugin of the app. */
export function registerZenAreas(areas: ZenAreas, guide: ZenAreaProvider): void {
  holder().$zenAreas = { areas, guide }
}

/**
 * Starting Zen (docs/zen-modus.md §4.4): the same for the hit "Zen · <area>" in the search and the button in the header.
 * The area is the page if it is a content area, else the one last visited on this device (cookie `zen_area`), else
 * the fallback of the app. A remembered path the person may not see any more (right, project) is dropped.
 */
export function useZen() {
  const route = useRoute()
  const { setMode } = useViewMode()
  const remembered = useCookie<string | null>('zen_area', { maxAge: 60 * 60 * 24 * 365, sameSite: 'lax', path: '/', default: () => null })
  const { areas, guide } = holder().$zenAreas ?? EVERYWHERE
  const { allowed, label } = guide()

  const area = computed(() => chooseZenArea(areas, route.path, remembered.value, allowed))

  /** "Website-Relaunch, Kanban" or "Meine Tasks". */
  const areaLabel = computed(() => label(area.value))

  /** Remembers the content area the person is in (called when the route changes). */
  function remember(): void {
    if (isContentArea(areas, route.path) && remembered.value !== rememberedArea(areas, route.path)) {
      remembered.value = rememberedArea(areas, route.path)
    }
  }

  async function start(): Promise<void> {
    const target = area.value

    setMode('calm')

    if (cleanPath(route.path) !== target) {
      await navigateTo(target)
    }
  }

  return { area, areaLabel, remember, start }
}
