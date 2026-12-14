import { mockNuxtImport, mountSuspended } from '@nuxt/test-utils/runtime'
import { ref } from 'vue'
import { beforeAll, describe, expect, it, vi } from 'vitest'
import DefaultLayout from '~/layouts/default.vue'
import VersionPage from '~/pages/system/version.vue'
import type { BuildInfo } from '~/utils/build-info'

vi.mock('@vue/apollo-composable', () => ({
  useQuery: () => ({ result: ref({ projects: [], trash: [] }), loading: ref(false) }),
  useMutation: () => ({ mutate: vi.fn(), loading: ref(false) })
}))

const build = ref<BuildInfo | null>(null)
const copyIdentifier = vi.fn()

mockNuxtImport('useBuildInfo', () => () => ({ info: build, load: async () => {}, copyIdentifier }))

const info = (environment: string | null): BuildInfo => ({ version: '1.1', build: '412', shortSha: 'a1b2c3d', builtAt: '2026-12-10T08:00:00Z', environment })

beforeAll(async () => {
  await useNuxtApp().$i18n.setLocale('de')
})

describe('sidebar: one line, details in the tooltip (Auftrag 109 A)', () => {
  it('shows version and MCP, no copy button, and the build in the tooltip', async () => {
    build.value = info('production')
    const layout = await mountSuspended(DefaultLayout, { route: '/' })
    const meta = layout.find('.app-meta')

    expect(meta.exists()).toBe(true)
    expect(meta.find('.app-version').exists()).toBe(true)
    expect(meta.find('.app-mcp-link').text()).toBe('MCP')
    expect(layout.find('[data-help="system.copyBuild"]').exists()).toBe(false)
    const tooltip = meta.find('wa-tooltip').text()
    expect(tooltip).toContain('Build 412 · a1b2c3d')
    expect(tooltip).not.toContain('PRODUCTION')
  })

  it('adds the environment when it is not production', async () => {
    build.value = info('test')
    const layout = await mountSuspended(DefaultLayout, { route: '/' })

    expect(layout.find('.app-meta wa-tooltip').text()).toContain('TEST')
  })

  it('shows only the version without build.json', async () => {
    build.value = null
    const layout = await mountSuspended(DefaultLayout, { route: '/' })
    const tooltip = layout.find('.app-meta wa-tooltip').text()

    expect(tooltip).toContain('Version')
    expect(tooltip).not.toContain('Build')
  })
})

describe('version page: this installation (Auftrag 109 B)', () => {
  it('shows build, commit and the copy button', async () => {
    build.value = info('test')
    const page = await mountSuspended(VersionPage)
    const block = page.find('.installation')

    expect(block.text()).toContain('Build 412 · a1b2c3d')
    expect(block.text()).toContain('TEST')
    await block.find('[data-help="system.copyBuild"]').trigger('click')
    expect(copyIdentifier).toHaveBeenCalled()
  })

  it('falls back to «Build unbekannt» without build.json', async () => {
    build.value = null
    const page = await mountSuspended(VersionPage)

    expect(page.find('.installation').text()).toContain('Build unbekannt')
    expect(page.find('[data-help="system.copyBuild"]').exists()).toBe(false)
  })
})
