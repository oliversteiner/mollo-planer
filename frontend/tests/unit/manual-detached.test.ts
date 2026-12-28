import { cpSync, mkdirSync, mkdtempSync, readdirSync, readFileSync, rmSync, writeFileSync } from 'node:fs'
import { tmpdir } from 'node:os'
import { join } from 'node:path'
import { afterEach, beforeEach, describe, expect, it } from 'vitest'
import planner from '../../../handbuch/config.mjs'
import { ROOT } from '../../scripts/manual.mjs'
// @ts-expect-error plain JavaScript module of the scripts folder
import { createManual } from '../../scripts/manual/build.mjs'
// @ts-expect-error plain JavaScript module of the scripts folder
import { createInventory } from '../../scripts/manual/inventory.mjs'
import { readLocales } from '../../scripts/locales.mjs'
import pottery from '../fixtures/manual/handbuch/config.mjs'

/**
 * The build of the manual is not tied to the planner (Auftrag 157): a second app with its own areas, right, tool and
 * page builds its manual with its configuration alone.
 */
const root = join(ROOT, 'frontend/tests/fixtures/manual')
const manual = createManual({ root, config: pottery, locales: readLocales() })
const built = manual.buildManual() as { files: Map<string, string>, errors: string[] }

describe('manual of another app', () => {
  it('builds the chapter with its own area, title and labels, and names no area of the planner', () => {
    expect(built.errors).toEqual([])
    expect(JSON.parse(built.files.get('frontend/app/data/manual-areas.json')!)).toEqual(['wheel', 'kiln', 'appendix'])
    expect(JSON.parse(built.files.get('frontend/app/data/manual/en.json')!)[0]).toMatchObject({ id: 'fire-pot', area: 'kiln', right: 'pot.fire' })
    expect(built.files.get('frontend/app/data/manual/de.json')).toContain('Brennen')
    expect(built.files.get('frontend/public/manual/llms.txt')).toContain('# Pottery manual for agents')

    const all = [...built.files.values()].join('\n')
    expect(all).not.toContain('Mollo')
    expect(planner.areas.filter((area: string) => all.includes(`"${area}"`))).toEqual([])
  })

  it('refuses an area of the planner', () => {
    const other = createManual({ root, config: { ...pottery, areas: ['wheel'] }, locales: readLocales() })

    expect(other.buildManual().errors.join(' ')).toContain('unknown area kiln')
  })

  it('reads its own pages, rights, commands and tools', () => {
    const inventory = createInventory({ root, config: pottery, manual })

    expect(inventory.inventory()).toEqual(['page /', 'page /pots/[id]', 'right pot.fire', 'command pot-fire', 'tool fire_pot'])
    expect(inventory.missing()).toEqual(inventory.withoutChapter())
  })
})

describe('a language without chapters (Auftrag 164 C)', () => {
  let copy: string
  const build = (config = pottery) => createManual({ root: copy, config, locales: readLocales() })

  beforeEach(() => {
    copy = mkdtempSync(join(tmpdir(), 'manual-'))
    cpSync(root, copy, { recursive: true })
    mkdirSync(join(copy, 'handbuch/fr'))
  })
  afterEach(() => rmSync(copy, { recursive: true }))

  it('is built only with a folder in handbuch/', () => {
    expect(manual.languages).toEqual(['de', 'en'])
    expect(build().languages).toEqual(['de', 'en', 'fr'])
  })

  it('shows the English chapters and says so; German and English stay as they are', () => {
    const { files, errors, gaps } = build().buildManual() as { files: Map<string, string>, errors: string[], gaps: string[] }
    const html = files.get('frontend/public/manual/fr/fire-pot.html')!

    expect(errors).toEqual([])
    expect(gaps).toEqual(['en/fire-pot.md has no counterpart in fr'])
    expect(html).toContain('<html lang="fr-CH">')
    expect(html).toContain('This page does not exist in Français yet. You see the English one.')
    expect(html).toContain('<div lang="en-GB" dir="ltr">')
    expect(files.get('frontend/public/manual/fr/fire-pot.md')).toMatch(/^> This page does not exist/)
    expect(files.get('frontend/public/manual/fr/llms.txt')).toContain('(fire-pot.md)')
    expect(JSON.parse(files.get('frontend/app/data/manual/fr.json')!)[0]).toMatchObject({ id: 'fire-pot', missing: true })

    for (const [path, content] of built.files) {
      expect(files.get(path), path).toBe(content)
    }
  })

  it('takes title, sentence and headings from the configuration, and its own chapter without the sentence', () => {
    const french = { ...pottery, texts: { ...pottery.texts, fr: { title: 'Poterie', intro: 'Ce que l\'atelier sait faire.', missing: 'Pas encore en français.', sections: { purpose: 'But' } } } }
    expect(build(french).buildManual().files.get('frontend/public/manual/fr/index.html')).toContain('Pas encore en français.')

    writeFileSync(join(copy, 'handbuch/fr/fire-pot.md'), '---\nid: fire-pot\ntitle: Cuire un pot\narea: kiln\nscope: app\nsince: 1.0\n---\n\n## But\n\nCuire.\n')
    const { files, errors, gaps } = build(french).buildManual()
    expect(errors).toEqual([])
    expect(gaps).toEqual([])
    expect(files.get('frontend/public/manual/fr/fire-pot.html')).toContain('<h2>But</h2>')
    expect(files.get('frontend/public/manual/fr/fire-pot.html')).not.toContain('Pas encore')
  })

  it('refuses a chapter the source language does not have', () => {
    writeFileSync(join(copy, 'handbuch/fr/seul.md'), '---\nid: seul\ntitle: Seul\ntype: appendix\n---\n\nTexte.\n')

    expect(build().buildManual().errors).toEqual(['fr/seul.md has no counterpart in en'])
  })
})

describe('the build itself', () => {
  it('names no path, area or name of the planner', () => {
    for (const file of readdirSync(join(ROOT, 'frontend/scripts/manual'))) {
      const code = readFileSync(join(ROOT, 'frontend/scripts/manual', file), 'utf8')

      expect(code, file).not.toMatch(/tools\/planer|backend\/|Mollo/)
      // «agents» is also the section «For agents» of every chapter.
      expect(planner.areas.filter((area: string) => area !== 'agents' && code.includes(`'${area}'`)), file).toEqual([])
    }
  })
})
