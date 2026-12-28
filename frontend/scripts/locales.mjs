import { existsSync, readFileSync } from 'node:fs'
import { join } from 'node:path'
import { fileURLToPath } from 'node:url'

/**
 * The languages of the app, from config/locales.json at the root of the repository (docs/languages.md): one list for the
 * backend, the frontend and the manual.
 */

/**
 * @typedef {{ code: string, region: string, name: string, direction: 'ltr' | 'rtl', status: 'draft' | 'beta' | 'stable', platform: string, ui: boolean }} LocaleEntry
 * @typedef {{ default: string, source: string, locales: LocaleEntry[] }} LocaleList
 */

const LIST = fileURLToPath(new URL('../../config/locales.json', import.meta.url))

/** @returns {LocaleList} */
export function readLocales(path = LIST) {
  return JSON.parse(readFileSync(path, 'utf8'))
}

/** The texts without the empty ones: locale:add makes the files of a new language with empty texts, and an empty text is a missing one. */
export function filledTexts(texts) {
  return Object.fromEntries(Object.entries(texts)
    .map(([key, value]) => [key, value && typeof value === 'object' ? filledTexts(value) : value])
    .filter(([, value]) => value !== ''))
}

/** Vite plugin: the language files come into the build without their empty texts, so those show in the source language. */
export function filledTextsPlugin() {
  return {
    name: 'filled-texts',
    load(id) {
      const path = id.split('?')[0]

      return /\/i18n\/locales\/[^/]+\.json$/.test(path) ? JSON.stringify(filledTexts(JSON.parse(readFileSync(path, 'utf8')))) : null
    }
  }
}

/**
 * The languages of the interface as the i18n module takes them. A draft only with `drafts` (development). A language
 * without its file is left out and named in `missing`: the build goes on without it.
 *
 * @param {LocaleList} list
 * @param {string} folder The folder with the files <code>.json
 * @param {{ drafts?: boolean }} [options]
 */
export function interfaceLocales(list, folder, { drafts = false } = {}) {
  const wanted = list.locales.filter(entry => entry.ui && (drafts || entry.status !== 'draft'))
  const missing = wanted.filter(entry => !existsSync(join(folder, `${entry.code}.json`))).map(entry => entry.code)

  for (const role of [list.default, list.source]) {
    if (missing.includes(role)) {
      throw new Error(`${role}.json is missing in ${folder}: the default and the source language need their texts.`)
    }
  }

  return {
    missing,
    locales: wanted.filter(entry => !missing.includes(entry.code)).map(entry => ({
      code: entry.code,
      language: entry.region,
      name: entry.name,
      dir: entry.direction,
      status: entry.status,
      file: `${entry.code}.json`
    }))
  }
}
