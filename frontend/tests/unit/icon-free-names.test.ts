import { readdirSync } from 'node:fs'
import { join } from 'node:path'
import { fileURLToPath } from 'node:url'
import { describe, expect, it } from 'vitest'
import { freeIconNames } from '../../app/utils/icon-free-names'
import { SUGGESTED_ICONS } from '../../app/utils/icon-search'
// @ts-expect-error plain JavaScript module of the scripts folder
import { allowedPro, appSources, iconNamesIn } from '../../scripts/check-no-new-pro.mjs'

const root = fileURLToPath(new URL('../../', import.meta.url))
/** Only "solid": the app asks for no other style, so an icon that is only in "regular" or "brands" would be missing. */
const solid = new Set(readdirSync(join(root, 'node_modules/@fortawesome/fontawesome-free/svgs-full/solid'))
  .filter(file => file.endsWith('.svg'))
  .map(file => file.slice(0, -4)))

describe('icon names for Font Awesome Free (Auftrag 160)', () => {
  it('give every Pro name of the guard an icon that Free has', () => {
    expect(allowedPro.icons.filter((name: string) => !(name in freeIconNames))).toEqual([])
    expect(Object.values(freeIconNames).filter(name => !solid.has(name))).toEqual([])
  })

  it('replace no icon that Free has itself', () => {
    expect(Object.keys(freeIconNames).filter(name => solid.has(name))).toEqual([])
  })

  it('cover every icon the code names', () => {
    const unknown = (appSources(join(root, '..')) as { file: string, text: string }[]).flatMap(({ file, text }) =>
      (iconNamesIn(text) as string[]).filter(name => !solid.has(name) && !(name in freeIconNames)).map(name => `${file}: ${name}`))

    expect(unknown).toEqual([])
  })

  it('leave enough suggestions in the picker', () => {
    expect(SUGGESTED_ICONS.filter(name => solid.has(name)).length).toBeGreaterThan(30)
  })
})
