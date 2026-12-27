// The address book of the kit (docs/kit-landkarte.md, Auftrag 135): contacts with a structured address. It knows no app
// and brings no page: the app puts the parts on pages of its own (tests/unit/kit-boundary.test.ts watches the border).
export default defineNuxtConfig({
  i18n: {
    locales: [
      { code: 'de', language: 'de-CH', name: 'Deutsch', file: 'de.json' },
      { code: 'en', language: 'en-GB', name: 'English', file: 'en.json' }
    ]
  }
})
