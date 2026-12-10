import { mockNuxtImport, mountSuspended, registerEndpoint } from '@nuxt/test-utils/runtime'
import { flushPromises } from '@vue/test-utils'
import { describe, expect, it } from 'vitest'
import { ref } from 'vue'
import StatusPage from '~/pages/system/status.vue'
import type { BuildInfo } from '~/utils/build-info'

const frontendBuild = ref<BuildInfo | null>(null)

mockNuxtImport('useApiBase', () => () => '')
mockNuxtImport('useViewer', () => () => ({ viewer: ref(null) }))
mockNuxtImport('useBuildInfo', () => () => ({ info: frontendBuild, load: async () => {}, copyIdentifier: async () => {} }))

const build = (shortSha: string): BuildInfo => ({ version: '1.1', build: '412', shortSha, builtAt: '2026-12-10T08:00:00Z', environment: 'test' })

async function mountWithBackend(shortSha: string) {
  frontendBuild.value = build('a1b2c3d')
  registerEndpoint('/status', () => ({ backend: 'ok', database: 'ok', apiVersion: 'v1', appVersion: '1.1', build: build(shortSha) }))
  registerEndpoint('/api', () => ({ data: { __typename: 'Query' } }))
  const wrapper = await mountSuspended(StatusPage)
  await flushPromises()

  return wrapper
}

describe('system status: builds of frontend and backend (Auftrag 96 D)', () => {
  it('shows build and commit of both, without a warning when they match', async () => {
    const wrapper = await mountWithBackend('a1b2c3d')
    const text = wrapper.text()

    expect(text).toContain('Frontend')
    expect(text.match(/Build 412 · a1b2c3d/g)).toHaveLength(2)
    expect(text).not.toContain('different states')
  })

  it('warns when the commits differ', async () => {
    const wrapper = await mountWithBackend('ffffff0')

    expect(wrapper.text()).toContain('Build 412 · ffffff0')
    expect(wrapper.text()).toContain('Frontend and backend run different states.')
  })
})
