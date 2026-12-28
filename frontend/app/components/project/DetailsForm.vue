<script setup lang="ts">
import { isEmptyDocument } from '~/utils/rich-text'
import type { PlanLocale } from '~/utils/plan-locale'
import { updateProjectMutation } from '~/graphql/settings'

/** Name, description, icon, mail language and GitHub repository of the project. */
const props = defineProps<{
  project: { id: string, name: string, description?: Record<string, unknown> | null, icon?: string | null, locale: PlanLocale, repository?: string | null }
}>()

const { t } = useI18n()
const toast = useToast()
const { errors, pending, run } = useGraphqlForm()

/** The help anchor of the field (hilfe.md, section 2); the done event is sent after the answer, not in the click. */
const HELP_REPOSITORY = 'project-settings.repository'

const state = reactive<{ name: string, description: Record<string, unknown> | null, icon: string | null, locale: PlanLocale, repository: string }>({ name: '', description: null, icon: null, locale: 'DE', repository: '' })

watch(() => props.project, (project) => {
  Object.assign(state, { name: project.name, description: project.description ?? null, icon: project.icon ?? null, locale: project.locale, repository: project.repository ?? '' })
}, { immediate: true })

const locales = computed(() => [
  { label: t('locale.DE'), value: 'DE' },
  { label: t('locale.EN'), value: 'EN' }
])

const { mutate } = useProjectMutation(updateProjectMutation)

async function submit(): Promise<void> {
  const result = await run(() => mutate({
    id: props.project.id,
    input: { name: state.name.trim(), description: isEmptyDocument(state.description) ? null : state.description, icon: state.icon, locale: state.locale, repository: state.repository.trim() || null }
  }))

  if (result) {
    if (state.repository.trim()) {
      window.dispatchEvent(new CustomEvent('help:done', { detail: { id: HELP_REPOSITORY } }))
    }
    toast.add({ title: t('settings.project.saved'), color: 'success' })
  }
}
</script>

<template>
  <wa-card>
    <h2
      slot="header"
      class="wa-heading-m"
    >
      {{ t('settings.project.title') }}
    </h2>

    <form
      class="wa-stack wa-gap-m"
      @submit.prevent="submit"
    >
      <FormInput
        v-model="state.name"
        name="name"
        :label="t('projects.fields.name')"
        :error="errors.name"
        required
      />
      <FormField
        :label="t('projects.fields.description')"
        :error="errors.description"
      >
        <RichTextEditor
          v-model="state.description"
          :placeholder="t('item.fields.descriptionPlaceholder')"
        />
      </FormField>
      <FormField
        :label="t('item.fields.icon')"
        :hint="t('projects.fields.iconHint')"
        :error="errors.icon"
      >
        <IconPicker
          v-model="state.icon"
          fallback="folder"
        />
      </FormField>
      <FormSelect
        v-model="state.locale"
        name="locale"
        :items="locales"
        :label="t('projects.fields.locale')"
        :hint="t('projects.fields.localeHint')"
        :error="errors.locale"
      />
      <FormInput
        v-model="state.repository"
        name="repository"
        autocomplete="off"
        spellcheck="false"
        placeholder="owner/name"
        :data-help="HELP_REPOSITORY"
        :label="t('projects.fields.repository')"
        :hint="t('projects.fields.repositoryHint')"
        :error="errors.repository"
      />
      <div>
        <wa-button
          type="submit"
          variant="brand"
          :loading="pending"
        >
          {{ t('common.save') }}
        </wa-button>
      </div>
    </form>
  </wa-card>
</template>
