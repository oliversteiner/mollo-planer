import { mkdirSync, mkdtempSync, writeFileSync } from 'node:fs'
import { tmpdir } from 'node:os'
import { join } from 'node:path'
import { describe, expect, it } from 'vitest'
// @ts-expect-error plain JavaScript module of the scripts folder
import { buildCatalog, proIcons, resolveIconSource } from '../../scripts/icon-source.mjs'

function root(options: { pro?: boolean, free?: boolean }): string {
  const dir = mkdtempSync(join(tmpdir(), 'icons-'))
  writeFileSync(join(dir, 'pro-assets.json'), JSON.stringify({ repository: 'example/pro-assets', ref: 'fontawesome-7.3.1', version: '7.3.1' }))

  if (options.pro) {
    mkdirSync(join(dir, 'vendor/fontawesome/7.3.1/duotone-light'), { recursive: true })
    writeFileSync(join(dir, 'vendor/fontawesome/7.3.1/catalog.json'), '{}')
  }

  if (options.free) {
    const free = join(dir, 'node_modules/@fortawesome/fontawesome-free')
    mkdirSync(join(free, 'svgs-full/solid'), { recursive: true })
    mkdirSync(join(free, 'metadata'), { recursive: true })
    writeFileSync(join(free, 'package.json'), JSON.stringify({ version: '7.3.1' }))
    writeFileSync(join(free, 'svgs-full/solid/rocket.svg'), '<svg></svg>')
    writeFileSync(join(free, 'metadata/icon-families.json'), JSON.stringify({ rocket: { label: 'Rocket', search: { terms: ['launch'] } } }))
  }

  return dir
}

describe('icon source', () => {
  it('is Font Awesome Free with a catalogue made from its metadata, also when the Pro icons lie in vendor/', () => {
    for (const pro of [false, true]) {
      const source = resolveIconSource(root({ pro, free: true }))

      expect(source).toMatchObject({ version: '7.3.1-free', style: 'solid' })
      expect(source.assets.map((asset: { baseURL: string }) => asset.baseURL)).toEqual(['/icons/7.3.1-free/solid', '/icons/7.3.1-free'])
      expect(source.assets.every((asset: { dir: string }) => !asset.dir.includes('vendor'))).toBe(true)
    }
  })

  it('names the Pro version the app looks for on the server; only the development server has files to serve', () => {
    expect(proIcons(root({ free: true }))).toEqual({ version: '7.3.1', style: 'duotone-light', assets: [] })
    expect(proIcons(root({ pro: true })).assets).toMatchObject([{ baseURL: '/icons-pro/7.3.1' }])
  })

  it('builds catalogue rows with label and search terms, the name as label if there is no metadata', () => {
    expect(buildCatalog(['rocket', 'zzz'], { rocket: { label: 'Rocket', search: { terms: ['launch', 'space'] } } }))
      .toEqual([['rocket', 'Rocket', 'launch space'], ['zzz', 'zzz', '']])
  })
})
