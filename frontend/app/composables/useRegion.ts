/** The region of the interface language for dates, numbers and money, for example "de-CH" (config/locales.json). */
export function useRegion() {
  const { locale, localeProperties } = useI18n()

  return computed(() => localeProperties.value.language ?? locale.value)
}
