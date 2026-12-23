import type { Ref } from 'vue'
import { globalSearchQuery } from '~/graphql/search'
import { parseRefs } from '~/utils/refs'

export interface GlobalSearchHit {
  kind: string
  id: string
  ref: string
  title: string
  context: string
  projectId?: string | null
  status?: string | null
  trashed: boolean
  archived: boolean
}

/** Pause after the last keystroke before it asks, so «k-1», «k-14», «k-149» do not each send a request. */
const DEBOUNCE_MS = 150

/**
 * Search by reference for the palette (Auftrag 127 B). When the text names a reference it asks after a short pause
 * (150 ms), otherwise nothing (title search comes later). Each answer replaces the last; an older request is cancelled and its answer
 * is ignored. `waiting` turns true only after 300 ms, so a quick answer does not make the list jump.
 */
export function useGlobalSearch(query: Ref<string>, projectId: Ref<string | null>) {
  // The client of the plugin (app/plugins/api.ts), read when asked: mounting the palette needs no client.
  const nuxtApp = useNuxtApp()

  const hits = ref<GlobalSearchHit[]>([])
  const missing = ref<string[]>([])
  const waiting = ref(false)
  /** True once the answer for the current text is in (so «not found» does not flash while asking). */
  const answered = ref(false)

  let sequence = 0
  let controller: AbortController | null = null
  let timer: ReturnType<typeof setTimeout> | undefined
  let pause: ReturnType<typeof setTimeout> | undefined

  const recognised = computed(() => parseRefs(query.value, projectId.value !== null))

  async function ask(text: string): Promise<void> {
    const current = ++sequence
    controller?.abort()
    controller = new AbortController()
    clearTimeout(timer)
    // The hits of the text before would lead Enter to the wrong place: they go while the new answer is on its way.
    hits.value = []
    missing.value = []
    answered.value = false
    timer = setTimeout(() => {
      if (current === sequence) {
        waiting.value = true
      }
    }, 300)

    try {
      const { data } = await nuxtApp.$apollo.query({
        query: globalSearchQuery,
        variables: { query: text, projectId: projectId.value },
        fetchPolicy: 'network-only',
        context: { fetchOptions: { signal: controller.signal } }
      })

      if (current !== sequence) {
        return
      }

      hits.value = data.globalSearch.refs
      missing.value = data.globalSearch.missing
    } catch {
      if (current !== sequence) {
        return
      }

      hits.value = []
      missing.value = []
    } finally {
      if (current === sequence) {
        clearTimeout(timer)
        waiting.value = false
        answered.value = true
      }
    }
  }

  watch([query, projectId], () => {
    if (recognised.value.length === 0) {
      sequence++
      controller?.abort()
      clearTimeout(timer)
      hits.value = []
      missing.value = []
      waiting.value = false
      answered.value = false
      clearTimeout(pause)

      return
    }

    // The old hits and the «not found» line go at once; the request follows after the pause (answered stays false).
    sequence++
    controller?.abort()
    clearTimeout(timer)
    clearTimeout(pause)
    hits.value = []
    missing.value = []
    waiting.value = false
    answered.value = false
    pause = setTimeout(() => void ask(query.value.trim()), DEBOUNCE_MS)
  })

  onScopeDispose(() => {
    sequence++
    controller?.abort()
    clearTimeout(timer)
    clearTimeout(pause)
  })

  return { hits, missing, waiting, answered, recognised }
}
