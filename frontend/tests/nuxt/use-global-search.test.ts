import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { effectScope, nextTick, ref } from 'vue'
import { useGlobalSearch } from '~/composables/useGlobalSearch'

/**
 * The lookup of the palette (Auftrag 127 B, 141 A): asks for a reference after a pause of 150 ms and not for other text, ignores the answer
 * of an older request, says «waiting» only after 300 ms, and an error leaves no hit behind.
 */
// The client of the plugin is replaced by a spy: no request leaves the test.
const query = vi.fn()

const answer = (refs: string[], missing: string[] = []) => ({ data: { globalSearch: { refs: refs.map(ref => ({ kind: 'task', id: '1', ref, title: ref, context: '', projectId: '2', status: 'open', trashed: false, archived: false })), missing } } })

function setup() {
  const text = ref('')
  const project = ref<string | null>(null)
  const scope = effectScope()
  const search = scope.run(() => useGlobalSearch(text, project))!

  return { text, project, search, scope }
}

beforeEach(() => {
  vi.useFakeTimers()
  query.mockReset()
  vi.spyOn(useNuxtApp().$apollo, 'query').mockImplementation(query)
})

afterEach(() => {
  vi.useRealTimers()
  vi.restoreAllMocks()
})

describe('useGlobalSearch', () => {
  it('asks for a reference and not for text without one', async () => {
    query.mockResolvedValue(answer(['k-1']))
    const { text, search } = setup()

    text.value = 'just words'
    await nextTick()
    expect(query).not.toHaveBeenCalled()
    expect(search.answered.value).toBe(false)

    text.value = 'k-1'
    await nextTick()
    await vi.advanceTimersByTimeAsync(150)
    expect(query).toHaveBeenCalledTimes(1)
    expect(query.mock.calls[0]![0].variables).toEqual({ query: 'k-1', projectId: null })
    expect(search.hits.value.map(hit => hit.ref)).toEqual(['k-1'])
    expect(search.answered.value).toBe(true)
  })

  it('keeps the answer of the newest request when an older one comes in late', async () => {
    let first!: (value: unknown) => void
    query.mockImplementationOnce(() => new Promise((resolve) => {
      first = resolve
    }))
    query.mockResolvedValueOnce(answer(['k-2']))
    const { text, search } = setup()

    text.value = 'k-1'
    await nextTick()
    await vi.advanceTimersByTimeAsync(150)
    text.value = 'k-2'
    await nextTick()
    await vi.advanceTimersByTimeAsync(150)
    first(answer(['k-1']))
    await vi.advanceTimersByTimeAsync(0)

    expect(search.hits.value.map(hit => hit.ref)).toEqual(['k-2'])
  })

  it('says waiting only after 300 ms, and the hits of the old text are gone meanwhile', async () => {
    query.mockResolvedValueOnce(answer(['k-1']))
    const { text, search } = setup()
    text.value = 'k-1'
    await nextTick()
    await vi.advanceTimersByTimeAsync(150)
    expect(search.hits.value).toHaveLength(1)

    query.mockImplementationOnce(() => new Promise(() => {}))
    text.value = 'k-2'
    await nextTick()
    expect(search.hits.value).toEqual([])
    await vi.advanceTimersByTimeAsync(150)
    await vi.advanceTimersByTimeAsync(299)
    expect(search.waiting.value).toBe(false)
    await vi.advanceTimersByTimeAsync(2)
    expect(search.waiting.value).toBe(true)
  })

  it('leaves no hit behind when the request fails, and resets when the reference is gone', async () => {
    query.mockResolvedValueOnce(answer(['k-1']))
    const { text, search } = setup()
    text.value = 'k-1'
    await nextTick()
    await vi.advanceTimersByTimeAsync(150)

    query.mockRejectedValueOnce(new Error('network'))
    text.value = 'k-2'
    await nextTick()
    await vi.advanceTimersByTimeAsync(150)
    expect(search.hits.value).toEqual([])
    expect(search.answered.value).toBe(true)

    text.value = 'words'
    await nextTick()
    expect(search.answered.value).toBe(false)
    expect(search.missing.value).toEqual([])
  })

  it('passes the project of the page on, for «M13»', async () => {
    query.mockResolvedValue(answer([]))
    const { text, project } = setup()

    project.value = '7'
    text.value = 'M13'
    await nextTick()
    await vi.advanceTimersByTimeAsync(150)

    expect(query.mock.calls[0]![0].variables).toEqual({ query: 'M13', projectId: '7' })
  })

  it('asks only once for quick typing, and shows no «not found» before the answer', async () => {
    query.mockResolvedValue(answer(['k-1497']))
    const { text, search } = setup()

    for (const typed of ['k-1', 'k-14', 'k-149', 'k-1497']) {
      text.value = typed
      await nextTick()
      await vi.advanceTimersByTimeAsync(40)
      expect(query).not.toHaveBeenCalled()
      expect(search.answered.value).toBe(false)
    }

    await vi.advanceTimersByTimeAsync(150)
    expect(query).toHaveBeenCalledTimes(1)
    expect(query.mock.calls[0]![0].variables.query).toBe('k-1497')
    expect(search.hits.value.map(hit => hit.ref)).toEqual(['k-1497'])
  })

  it('asks nothing when the reference is gone before the pause is over', async () => {
    const { text } = setup()

    text.value = 'k-1'
    await nextTick()
    text.value = 'words'
    await nextTick()
    await vi.advanceTimersByTimeAsync(500)

    expect(query).not.toHaveBeenCalled()
  })
})
