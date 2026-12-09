<script setup lang="ts">
/**
 * The fields of a persona (docs/ux-agenten.md 7.2, 8.2): name, role, default model, instructions and, for an agent, the
 * opening line; for a template the description that stands on its card. The same form for both, so they look the same.
 * It saves nothing: the page around it has the button and the question about unsaved changes.
 */
export interface PersonaValues {
  name: string
  roleLabel: string
  defaultModel: string
  instructions: Record<string, unknown> | null
  startPrompt: string
  description: string
}

const props = defineProps<{
  models: readonly string[]
  /** `template`: with description, without opening line, hint for templates. */
  kind: 'agent' | 'template'
  errors?: Readonly<Record<string, string>>
}>()

const values = defineModel<PersonaValues>({ required: true })

const { t } = useI18n()
const errors = computed(() => props.errors ?? {})
const modelItems = computed(() => props.models.map(model => ({ label: modelName(model), value: model })))
const hintKey = computed(() => (props.kind === 'agent' ? 'agents.persona.instructionsHint' : 'agents.persona.instructionsHintTemplate'))

function set<K extends keyof PersonaValues>(key: K, value: PersonaValues[K]): void {
  values.value = { ...values.value, [key]: value }
}
</script>

<template>
  <div class="wa-stack wa-gap-m">
    <FormInput
      :model-value="values.name"
      name="name"
      :label="t('agents.persona.name')"
      :hint="kind === 'agent' ? t('agents.persona.nameHint') : undefined"
      :error="errors.name"
      maxlength="120"
      required
      @update:model-value="set('name', $event)"
    />
    <FormInput
      :model-value="values.roleLabel"
      name="role"
      :label="t('agents.persona.role')"
      :hint="t('agents.persona.roleHint')"
      :error="errors.roleLabel"
      maxlength="60"
      @update:model-value="set('roleLabel', $event)"
    />
    <FormTextarea
      v-if="kind === 'template'"
      :model-value="values.description"
      name="description"
      :label="t('agents.templates.description')"
      :hint="t('agents.templates.descriptionHint')"
      :error="errors.description"
      rows="3"
      maxlength="300"
      required
      @update:model-value="set('description', $event)"
    />
    <FormSelect
      :model-value="values.defaultModel"
      :items="modelItems"
      :label="t('agents.persona.model')"
      :hint="t('agents.persona.modelHint')"
      :error="errors.defaultModel"
      @update:model-value="set('defaultModel', $event ?? '')"
    />
    <FormField
      :label="t('agents.persona.instructions')"
      :error="errors.instructions"
    >
      <RichTextEditor
        :model-value="values.instructions"
        profile="document"
        @update:model-value="set('instructions', $event)"
      />
      <i18n-t
        :keypath="hintKey"
        tag="p"
        scope="global"
        class="persona-hint"
      >
        <template #link>
          <NuxtLink to="/admin/agents?tab=rules">
            {{ t('agents.persona.sharedRulesLink') }}
          </NuxtLink>
        </template>
      </i18n-t>
    </FormField>
    <FormTextarea
      v-if="kind === 'agent'"
      :model-value="values.startPrompt"
      name="start-prompt"
      :label="t('agents.persona.startPrompt')"
      :hint="t('agents.persona.startPromptHint')"
      :error="errors.startPrompt"
      rows="3"
      maxlength="500"
      @update:model-value="set('startPrompt', $event)"
    />
  </div>
</template>

<style scoped>
.persona-hint {
  margin: var(--wa-space-xs) 0 0;
  color: var(--wa-color-text-quiet);
  font-size: var(--wa-font-size-s);
}
</style>
