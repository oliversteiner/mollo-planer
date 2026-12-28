import { readdirSync } from 'node:fs'
import { fileURLToPath } from 'node:url'

// The address book of the kit (docs/kit-landkarte.md, Auftrag 135): contacts with a structured address. It knows no app
// and brings no page: the app puts the parts on pages of its own (tests/unit/kit-boundary.test.ts watches the border).
// It brings its texts in the languages it has; which of them the app offers, with name and region, the app decides.
const files = readdirSync(fileURLToPath(new URL('./i18n/locales', import.meta.url))).filter(file => file.endsWith('.json'))

export default defineNuxtConfig({
  i18n: {
    locales: files.map(file => ({ code: file.replace(/\.json$/, ''), file }))
  }
})
