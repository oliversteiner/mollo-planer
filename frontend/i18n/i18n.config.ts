import list from '../../config/locales.json'

// A text a language does not have yet shows in the source language, never as its key.
export default defineI18nConfig(() => ({
  fallbackLocale: list.source as 'en'
}))
