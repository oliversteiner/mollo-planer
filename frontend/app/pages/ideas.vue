<script setup lang="ts">
/**
 * «Arbeitsplatz > Ideen»: all the ideas the person reads, with the project filter. The list itself is IdeaList, which
 * the menu entry «Ideen» of a project uses too (Auftrag 90).
 */
const { t } = useI18n()
const list = ref<{ openDialog: () => void, filter: string } | null>(null)

useHead({ title: () => t('ideas.title') })
</script>

<template>
  <PageFrame
    :title="t('ideas.title')"
    :breadcrumbs="[{ label: t('nav.workspace'), to: '/' }, { label: t('ideas.title') }]"
    :description="list?.filter === 'FOR_ME' ? t('ideas.forMeIntro') : t('ideas.intro')"
  >
    <template #actions>
      <wa-button
        variant="brand"
        data-help="idea.create"
        @click="list?.openDialog()"
      >
        <wa-icon
          slot="start"
          name="plus"
        ></wa-icon>
        {{ t('ideas.new') }}
      </wa-button>
    </template>

    <IdeaList ref="list" />
  </PageFrame>
</template>
