import { describe, expect, it } from 'vitest'
// @ts-expect-error plain script without types
import { planerVersion, versionInfo } from '../../scripts/cli-pack.mjs'

/** The package of the command line tool in the build (Auftrag 79 A). */
describe('cli-pack', () => {
  it('takes the highest released version of the Planer as the version of the tool', () => {
    const versions = [
      { major: 1, minor: 2, status: 'geplant' },
      { major: 1, minor: 1, status: 'veröffentlicht' },
      { major: 0, minor: 9, status: 'veröffentlicht' }
    ]

    expect(planerVersion({ versions })).toBe('1.1.0')
    expect(planerVersion({ versions: [] })).toBe('0.0.0')
  })

  it('names the MCP server from the address of the API, and nothing without it', () => {
    expect(versionInfo({ version: '1.1.0', build: 'b', apiBase: 'https://api.planer.example.com/' })).toEqual({ version: '1.1.0', build: 'b', mcpUrl: 'https://api.planer.example.com/mcp' })
    expect(versionInfo({ version: '1.1.0', build: 'b', apiBase: '' })).toEqual({ version: '1.1.0', build: 'b' })
  })
})
