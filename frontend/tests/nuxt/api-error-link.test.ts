import { gql } from '@apollo/client/core'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import type { ApiError } from '~/utils/api'

/**
 * The error link of the Apollo client in plugins/api.ts (Auftrag 141 A): a request that was cancelled on purpose
 * (AbortError) raises no message; a server error (500) and an unreachable server still do. The real client of the
 * plugin runs; only `fetch` is replaced.
 */
const probe = gql`query Probe { __typename }`

let errors: ApiError[]
let stop: () => void

beforeEach(() => {
  // The CSRF cookie is there, so the client asks for nothing before the request.
  document.cookie = 'XSRF-TOKEN=test-token'
  errors = []
  stop = useNuxtApp().$apiErrors.on(error => errors.push(error))
})

afterEach(() => {
  stop()
  vi.unstubAllGlobals()
  document.cookie = 'XSRF-TOKEN=; expires=Thu, 01 Jan 1970 00:00:00 GMT'
})

async function run(): Promise<void> {
  await useNuxtApp().$apollo.query({ query: probe, fetchPolicy: 'network-only' }).catch(() => undefined)
}

describe('error link of the Apollo client', () => {
  it('raises no message for a request that was cancelled on purpose', async () => {
    vi.stubGlobal('fetch', vi.fn().mockRejectedValue(new DOMException('The operation was aborted.', 'AbortError')))

    await run()

    expect(errors).toEqual([])
  })

  it('still raises a message for a server error (500)', async () => {
    vi.stubGlobal('fetch', vi.fn().mockResolvedValue(new Response('{}', { status: 500, headers: { 'Content-Type': 'application/json' } })))

    await run()

    expect(errors).toHaveLength(1)
  })

  it('still raises a message for a server that cannot be reached', async () => {
    vi.stubGlobal('fetch', vi.fn().mockRejectedValue(new TypeError('Failed to fetch')))

    await run()

    expect(errors).toHaveLength(1)
    expect(errors[0]!.kind).toBe('network')
  })
})
