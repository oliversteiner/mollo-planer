<script setup lang="ts">
/**
 * Choice of the interface language (remembered by the i18n module in a
 * cookie), each by its own name; a language with gaps is marked as beta. With `label` the field shows it; without, it is named for screen
 * readers only.
 */
defineProps<{ label?: string }>()

const { t, locale, locales, setLocale } = useI18n()

const items = computed(() => locales.value.map(entry => ({
  label: entry.name ?? entry.code,
  value: entry.code,
  description: entry.status === 'beta' ? t('settings.languageBeta') : undefined
})))
</script>

<template>
  <FormSelect
    :model-value="locale"
    :items="items"
    :label="label ?? t('settings.language')"
    :hide-label="!label"
    size="s"
    @update:model-value="value => value && setLocale(value as typeof locale)"
  />
</template>
