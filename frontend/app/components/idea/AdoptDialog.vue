<script setup lang="ts">
import { useMutation } from '@vue/apollo-composable'
import type { AdoptIdeaMutation } from '~/graphql/generated/graphql'
import { adoptIdeaMutation } from '~/graphql/ideas'
import { countsText, newCounts, readPlan } from '~/utils/assistant'

/**
 * Adopting a proposal of an agent (docs/ux-agenten.md 14.3): one dialog with the name of the new project (kind
 * PROJECT), the preview of what comes in and who becomes what. On opening the server checks the draft once more (dry
 * run): is it no longer valid the dialog says so and "Create project" stays locked, the way out is the assistant.
 */
type Result = AdoptIdeaMutation['adoptIdea']

export interface ProposalToAdopt {
  id: string
  title: string
  kind: 'PROJECT' | 'PLAN' | null
  draft: string | null
  project: { id: string, name: string } | null
  author: { name: string, isAgent: boolean }
}

const props = defineProps<{ idea: ProposalToAdopt }>()
const emit = defineEmits<{
  adopted: [result: { projectId: string | null, name: string }]
  assistant: []
}>()
const open = defineModel<boolean>('open', { default: false })

const { t } = useI18n()
const isProject = computed(() => props.idea.kind !== 'PLAN')
const document = computed(() => readPlan(props.idea.draft))
const counts = computed(() => (document.value ? countsText(newCounts(document.value), (kind, count) => t(`assistant.counts.${kind}`, { count }, count)) : null))

/** Who becomes what: the adopting person owns a new project; the author joins it (an agent with the role Agent). */
const roles = computed(() => {
  if (!isProject.value) {
    return t('ideas.adopt.rolesPlan')
  }

  return t(props.idea.author.isAgent ? 'ideas.adopt.rolesAgent' : 'ideas.adopt.rolesMember', { name: props.idea.author.name })
})

const name = ref('')
const preview = ref<Result | null>(null)
const checking = ref(false)
const failure = ref<string | null>(null)
const { mutate, loading: adopting } = useMutation(adoptIdeaMutation, { context: { silentErrors: true } })

async function check() {
  preview.value = null
  failure.value = null
  checking.value = true

  try {
    const response = await mutate({ id: props.idea.id, projectName: isProject.value ? name.value.trim() || null : null, dryRun: true })

    preview.value = response?.data?.adoptIdea ?? null
  } catch {
    failure.value = t('ideas.adopt.checkFailed')
  } finally {
    checking.value = false
  }
}

watch(open, (value) => {
  if (value) {
    name.value = document.value?.project.name?.trim() || props.idea.title
    void check()
  }
}, { immediate: true })

const errors = computed(() => preview.value?.errors ?? [])
const canAdopt = computed(() => !checking.value && !adopting.value && preview.value !== null && preview.value.ok && (!isProject.value || name.value.trim().length >= 2))

async function adopt() {
  failure.value = null

  try {
    const response = await mutate({ id: props.idea.id, projectName: isProject.value ? name.value.trim() : null, dryRun: false })
    const result = response?.data?.adoptIdea

    if (result?.ok) {
      open.value = false
      emit('adopted', { projectId: result.projectId ?? props.idea.project?.id ?? null, name: isProject.value ? name.value.trim() : (props.idea.project?.name ?? '') })
    } else {
      preview.value = result ?? null
    }
  } catch {
    failure.value = t('ideas.adopt.failed')
  }
}
</script>

<template>
  <AppDialog
    v-model:open="open"
    :label="isProject ? t('ideas.adopt.titleProject') : t('ideas.adopt.titlePlan')"
  >
    <div class="wa-stack wa-gap-m adopt">
      <FormInput
        v-if="isProject"
        v-model="name"
        :label="t('ideas.adopt.name')"
        :hint="t('ideas.adopt.nameHint')"
        required
      />
      <p
        v-else
        class="adopt-quiet"
      >
        {{ t('ideas.adopt.target', { project: idea.project?.name ?? '' }) }}
      </p>

      <wa-skeleton
        v-if="checking"
        effect="sheen"
        class="adopt-skeleton"
      ></wa-skeleton>

      <AppCallout
        v-if="errors.length"
        variant="danger"
        :title="t('ideas.adopt.invalid')"
      >
        <ul class="adopt-list">
          <li
            v-for="(item, index) in errors"
            :key="index"
          >
            {{ item.message }}
          </li>
        </ul>
        <p>{{ t('ideas.adopt.invalidHint') }}</p>
        <wa-button
          size="small"
          variant="neutral"
          appearance="outlined"
          @click="emit('assistant')"
        >
          <wa-icon
            slot="start"
            name="wand-magic-sparkles"
          ></wa-icon>
          {{ t('ideas.adjust') }}
        </wa-button>
      </AppCallout>
      <AppCallout
        v-if="failure"
        variant="danger"
        :description="failure"
      />

      <template v-if="document && !errors.length">
        <p
          v-if="counts"
          class="adopt-quiet"
        >
          {{ t('ideas.draftCounts', { list: counts }) }}
        </p>
        <div class="adopt-preview">
          <PlanerTree
            :document="document"
            :changes="preview?.changes ?? []"
          />
        </div>
        <p>
          {{ roles }}
        </p>
      </template>
    </div>

    <template #footer>
      <wa-button
        appearance="plain"
        variant="neutral"
        @click="open = false"
      >
        {{ t('common.cancel') }}
      </wa-button>
      <wa-button
        variant="brand"
        :loading="adopting"
        :disabled="!canAdopt"
        @click="adopt"
      >
        {{ isProject ? t('ideas.adopt.confirmProject') : t('ideas.adopt.confirmPlan') }}
      </wa-button>
    </template>
  </AppDialog>
</template>

<style scoped>
.adopt-quiet {
  margin: 0;
  color: var(--wa-color-text-quiet);
}

.adopt-skeleton {
  block-size: 6rem;
}

.adopt-preview {
  max-block-size: 50vh;
  overflow-y: auto;
}

.adopt-list {
  margin: 0;
  padding-inline-start: var(--wa-space-l);
}
</style>
