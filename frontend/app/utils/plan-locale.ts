/** The language of a project or a template as the API writes it: the scalar LocaleCode, here only the languages of planer-v2. */
export type PlanLocale = 'DE' | 'EN'

/**
 * The language a new project or template starts with: that of the interface (Auftrag 170). planer-v2 knows German and English
 * only, every other language of the interface gets English.
 */
export function suggestPlanLocale(interfaceLocale: string): PlanLocale {
  return interfaceLocale === 'de' ? 'DE' : 'EN'
}
