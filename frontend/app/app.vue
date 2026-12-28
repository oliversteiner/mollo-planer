<script setup lang="ts">
const { localeProperties, t } = useI18n()
const region = useRegion()

useHead({
  htmlAttrs: {
    lang: region,
    dir: () => localeProperties.value.dir ?? 'ltr',
    // Theme Matter with its palette and brand colour (assets/css/webawesome.css).
    class: 'wa-theme-matter wa-palette-mild wa-brand-purple'
  },
  titleTemplate: title => (title ? `${title} · ${t('app.name')}` : t('app.name')),
  meta: [{ name: 'viewport', content: 'width=device-width, initial-scale=1' }]
})
</script>

<template>
  <NuxtLayout>
    <NuxtPage />
  </NuxtLayout>
</template>
