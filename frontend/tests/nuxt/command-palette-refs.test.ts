import { mockNuxtImport, mountSuspended } from '@nuxt/test-utils/runtime'
import { beforeAll, beforeEach, describe, expect, it, vi } from 'vitest'
import { computed, nextTick, ref } from 'vue'
import commands from '~/plugins/commands'
import CommandPalette from '#layers/core/app/components/command/CommandPalette.vue'
import type { GlobalSearchHit } from '~/composables/useGlobalSearch'

/**
 * The search by reference in the palette (Auftrag 127 B): hits on top, Enter jumps, a reference without a hit says so.
 * The lookup itself (useGlobalSearch) is replaced by controllable values.
 */
const hits = ref<GlobalSearchHit[]>([])
const missing = ref<string[]>([])
const answered = ref(false)
const recognised = ref<unknown[]>([])
const go = vi.hoisted(() => vi.fn())

mockNuxtImport('useGlobalSearch', () => () => ({ hits, missing, waiting: ref(false), answered, recognised }))
mockNuxtImport('navigateTo', () => go)
mockNuxtImport('useViewMode', () => () => ({ mode: computed(() => 'full'), focusing: computed(() => false), setMode: vi.fn(), leaveFocus: vi.fn() }))
mockNuxtImport('useCommandPalette', () => () => ({ open: ref(true), hide: vi.fn(), show: vi.fn() }))

vi.mock('@vue/apollo-composable', () => ({
  useQuery: () => ({ result: ref({ projects: [] }), loading: ref(false), error: ref(null), refetch: vi.fn() }),
  useMutation: () => ({ mutate: vi.fn() }),
  useApolloClient: () => ({ resolveClient: () => ({}) })
}))

const task: GlobalSearchHit = { kind: 'task', id: '1460', ref: 'k-1460', title: 'Fix the thing', context: 'Mollo Planer › 1.8 › Search', projectId: '2', status: 'done', trashed: false, archived: false }

beforeAll(async () => {
  // The entries of the planner; with the mocked Apollo module its plugins do not run by themselves.
  const app = useNuxtApp()
  await app.runWithContext(() => commands(app))
  await useNuxtApp().$i18n.setLocale('en')
})

beforeEach(() => {
  hits.value = []
  missing.value = []
  answered.value = false
  recognised.value = []
  go.mockClear()
})

describe('palette: references', () => {
  it('puts the hit on top with its reference, context and state, and Enter jumps', async () => {
    hits.value = [task]
    answered.value = true
    recognised.value = [{}]
    const palette = await mountSuspended(CommandPalette, { props: { can: () => true } })
    const first = palette.find('.command-item')

    expect(first.attributes('aria-selected')).toBe('true')
    expect(first.text()).toContain('Fix the thing')
    expect(first.text()).toContain('k-1460')
    expect(first.text()).toContain('Mollo Planer › 1.8 › Search')
    expect(first.text()).toContain('Done')
    expect(palette.findAll('.command-group')[0]!.text().toLowerCase()).toBe('hits')

    await palette.find('#command-search').trigger('keydown', { key: 'Enter' })
    await nextTick()
    expect(go).toHaveBeenCalledWith('/projects/2?task=1460')
  })

  it('says a reference was not found or is not allowed, instead of «Nothing found»', async () => {
    missing.value = ['k-1460']
    answered.value = true
    recognised.value = [{}]
    const palette = await mountSuspended(CommandPalette, { props: { can: () => true } })

    expect(palette.text()).toContain('k-1460 not found or no access.')
    expect(palette.text()).not.toContain('Nothing found.')
  })

  it('shows several hits in the order given and marks a deleted one', async () => {
    hits.value = [task, { ...task, kind: 'todo', id: '9', ref: 't-9', title: 'A todo', trashed: true }]
    answered.value = true
    recognised.value = [{}, {}]
    const palette = await mountSuspended(CommandPalette, { props: { can: () => true } })
    const items = palette.findAll('.command-item')

    expect(items[0]!.text()).toContain('k-1460')
    expect(items[1]!.text()).toContain('t-9')
    expect(items[1]!.text()).toContain('in the trash')
    expect(palette.find('[aria-live="polite"]').text()).toBe('2 hits')
  })

  it('has no hit group for a text without a reference', async () => {
    const palette = await mountSuspended(CommandPalette, { props: { can: () => true } })

    expect(palette.text().toLowerCase()).not.toContain('hits')
  })
})
