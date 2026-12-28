import { mkdirSync, mkdtempSync, rmSync, writeFileSync } from 'node:fs'
import { tmpdir } from 'node:os'
import { join } from 'node:path'
import { afterEach, beforeEach, describe, expect, it } from 'vitest'
import { filledTexts, filledTextsPlugin, interfaceLocales, readLocales } from '../../scripts/locales.mjs'

/** One list of languages for backend, frontend and manual (Auftrag 164 B). */
describe('languages of the interface', () => {
  let folder: string
  const entry = (code: string, changes = {}) => ({ code, region: code, name: code, direction: 'ltr' as const, status: 'stable' as const, platform: 'web', ui: true, ...changes })
  const list = (...locales: ReturnType<typeof entry>[]) => ({ default: 'de', source: 'en', locales: [entry('de'), entry('en'), ...locales] })
  const codes = (result: ReturnType<typeof interfaceLocales>) => result.locales.map(locale => locale.code)

  beforeEach(() => {
    folder = mkdtempSync(join(tmpdir(), 'locales-'))
    for (const code of ['de', 'en', 'it', 'rm']) {
      writeFileSync(join(folder, `${code}.json`), '{}')
    }
  })
  afterEach(() => rmSync(folder, { recursive: true }))

  it('reads the list of the repository', () => {
    const { locales, default: fallback, source } = readLocales()

    expect(locales.map(locale => `${locale.code} ${locale.region} ${locale.status}`)).toEqual(['de de-CH stable', 'en en-GB stable', 'fr fr-CH beta', 'it it-CH beta'])
    expect([fallback, source]).toEqual(['de', 'en'])
  })

  it('gives the i18n module name, region, direction and file', () => {
    expect(interfaceLocales(readLocales(), folder).locales[0]).toEqual({ code: 'de', language: 'de-CH', name: 'Deutsch', dir: 'ltr', status: 'stable', file: 'de.json' })
  })

  it('leaves a language without its file out and names it', () => {
    const result = interfaceLocales(list(entry('fr', { status: 'beta' }), entry('it', { status: 'beta' })), folder)

    expect(codes(result)).toEqual(['de', 'en', 'it'])
    expect(result.missing).toEqual(['fr'])
  })

  it('takes an empty text for a missing one, so the source language shows', () => {
    const texts = { save: '', nested: { title: 'Titre', hint: '' }, none: { a: '' } }
    const file = join(folder, 'i18n', 'locales', 'fr.json')
    mkdirSync(join(folder, 'i18n', 'locales'), { recursive: true })
    writeFileSync(file, JSON.stringify(texts))

    expect(filledTexts(texts)).toEqual({ nested: { title: 'Titre' }, none: {} })
    expect(filledTextsPlugin().load(`${file}?import`)).toBe('{"nested":{"title":"Titre"},"none":{}}')
    expect(filledTextsPlugin().load(join(folder, 'it.json'))).toBeNull()
  })

  it('shows a draft in development only, and a language for content never', () => {
    const languages = list(entry('it', { status: 'draft' }), entry('rm', { ui: false }))

    expect(codes(interfaceLocales(languages, folder))).toEqual(['de', 'en'])
    expect(codes(interfaceLocales(languages, folder, { drafts: true }))).toEqual(['de', 'en', 'it'])
  })

  it('stops when the default or the source language has no file', () => {
    rmSync(join(folder, 'en.json'))

    expect(() => interfaceLocales(list(), folder)).toThrow('en.json is missing')
  })
})
