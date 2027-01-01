import { computed } from 'vue'

export type ViewMode = 'full' | 'calm' | 'focus'

/** What "focus" shows: a kind the app knows (in the planner task, todo, document) and its id. */
export interface FocusTarget {
  kind: string
  id: string
}

/** How the address names an element in focus. A kind without this is a page of its own: `?focus=1` is enough. */
export interface FocusQuery {
  /** The parameter with the id. */
  query: string
  /** The parameter stays when the focus is left, because the element is open in the normal view too. */
  stays: boolean
}

/** The kinds of this app instance with their parameter. */
function focusQueries(): Record<string, FocusQuery> {
  const holder = useNuxtApp() as unknown as { $focusQueries?: Record<string, FocusQuery> }

  return holder.$focusQueries ??= {}
}

/** Registers the parameter of a kind, in a plugin of the app. */
export function registerFocusTarget(kind: string, query: FocusQuery): void {
  focusQueries()[kind] = query
}

/** The calm mode survives the page: a cookie for a year (docs/zen-modus.md §4.1). */
export function parseStoredMode(value: unknown): 'full' | 'calm' {
  return value === 'calm' ? 'calm' : 'full'
}

/**
 * The only source of the view (docs/zen-modus.md): "full" (as before), "calm" (stored per device in the cookie
 * `view_mode`) and "focus" (one element, bound to the URL: `?focus=1`, so back, reload and shared links work).
 * Focus ends when the element is left; then the stored mode applies again.
 */
export function useViewMode() {
  const route = useRoute()
  const router = useRouter()
  const targets = focusQueries()
  const stored = useCookie<string>('view_mode', { default: () => 'full', maxAge: 60 * 60 * 24 * 365, sameSite: 'lax', path: '/' })

  const calm = computed(() => parseStoredMode(stored.value) === 'calm')
  const focusing = computed(() => route.query.focus === '1')
  const mode = computed<ViewMode>(() => (focusing.value ? 'focus' : calm.value ? 'calm' : 'full'))

  /** Sets the stored mode ("focus" is not stored: it comes from the URL). */
  function setMode(next: 'full' | 'calm'): void {
    stored.value = next
  }

  function toggleCalm(): void {
    setMode(calm.value ? 'full' : 'calm')
  }

  /** Opens the element alone. The caller knows the element; it is the page of the route with `?focus=1`. */
  async function enterFocus(target?: FocusTarget): Promise<void> {
    const query: Record<string, string> = { ...(route.query as Record<string, string>), focus: '1' }

    const parameter = target && targets[target.kind]?.query

    if (target && parameter) {
      query[parameter] = target.id
    }

    await router.push({ path: route.path, query })
  }

  /** Back to the stored mode: removes `?focus=1` (the history entry of the focus is replaced, not piled up). */
  async function leaveFocus(): Promise<void> {
    const gone = ['focus', ...Object.values(targets).filter(target => !target.stays).map(target => target.query)]
    const query = Object.fromEntries(Object.entries(route.query).filter(([name]) => !gone.includes(name)))

    await router.replace({ path: route.path, query })
  }

  return { mode, calm, focusing, setMode, toggleCalm, enterFocus, leaveFocus }
}
