import { readFileSync } from 'node:fs'
import { describe, expect, it } from 'vitest'

const read = (path: string): string => readFileSync(new URL(`../../${path}`, import.meta.url), 'utf8')
const manifest = JSON.parse(read('public/site.webmanifest')) as Record<string, unknown>

/** The values of the web app manifest (Auftrag 115 A). */
describe('site.webmanifest', () => {
  it('has a stable identity, a scope and an English description', () => {
    expect(manifest).toMatchObject({ id: '/', scope: '/', start_url: '/', display: 'standalone', lang: 'en', categories: ['productivity', 'business'] })
    expect(manifest.description).toMatch(/^Plan projects .+\.$/)
  })

  it('has the light bar colour of the page as theme and background colour', () => {
    const light = /content: '(#[0-9a-f]{6})', media: '\(prefers-color-scheme: light\)'/.exec(read('nuxt.config.ts'))?.[1]

    expect(light).toBeDefined()
    expect(manifest.theme_color).toBe(light)
    expect(manifest.background_color).toBe(light)
  })
})
