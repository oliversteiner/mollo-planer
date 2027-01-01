<script setup lang="ts">
import type { ProjectFolder } from '~/utils/project-folders'
import { folderNameProblem, MAX_FOLDER_NAME, MAX_FOLDERS } from '~/utils/project-folders'

/**
 * «In Ordner verschieben» (Auftrag 117): one of the folders, none, or a new one whose name and icon are asked for right
 * here (R11). The button appears when something would change.
 */
const props = defineProps<{
  project: { id: string, name: string }
  /** The folder the project is in now. */
  current: string | null
  folders: readonly ProjectFolder[]
  /** Opens with «Neuer Ordner …» selected. */
  createNew?: boolean
}>()

const open = defineModel<boolean>('open', { default: false })

const emit = defineEmits<{ moved: [folder: ProjectFolder | null] }>()

const { t } = useI18n()
const { createWith, assign } = useProjectFolders()
const { errors, pending, run } = useGraphqlForm()

const NEW = 'new'
const before = computed(() => props.current ?? '')
const choice = ref('')
const name = ref('')
const icon = ref<string | null>(null)
const tried = ref(false)
/** The names when the dialog opened: after creating, the new folder is in the list before the dialog has closed. */
const taken = ref<string[]>([])
const full = computed(() => props.folders.length >= MAX_FOLDERS)

watch(open, (isOpen) => {
  if (isOpen) {
    choice.value = props.createNew && !full.value ? NEW : before.value
    taken.value = props.folders.map(folder => folder.name)
    name.value = ''
    icon.value = null
    tried.value = false
    errors.value = {}
  }
}, { immediate: true })

const problem = computed(() => folderNameProblem(name.value, taken.value))
const nameError = computed(() => tried.value && problem.value ? t(`folders.${problem.value}`) : errors.value.name)
/** A message that belongs to no field shown here, for example: the folder was deleted in another window. */
const general = computed(() => Object.entries(errors.value).filter(([key]) => key !== 'name').map(([, message]) => message).join(' '))

const field = useTemplateRef<{ $el: HTMLElement }>('field')

async function submit(): Promise<void> {
  // The Enter key comes here too, while the button is loading.
  if (pending.value) {
    return
  }
  const target = choice.value

  if (target !== NEW) {
    if (await run(async () => {
      await assign(props.project.id, target || null)

      return true
    })) {
      done(props.folders.find(folder => folder.id === target) ?? null)
    } else if (!props.folders.some(folder => folder.id === target)) {
      choice.value = before.value
    }

    return
  }

  tried.value = true
  const folder = problem.value ? null : await run(() => createWith(name.value, icon.value, props.project.id))

  if (folder) {
    done(folder)
  } else {
    await focusWhenReady(field.value?.$el)
  }
}

function done(folder: ProjectFolder | null): void {
  open.value = false
  emit('moved', folder)
}
</script>

<template>
  <AppDialog
    v-model:open="open"
    :label="t('folders.moveTitle')"
    :description="project.name"
  >
    <wa-radio-group
      :label="t('folders.folder')"
      :value="choice"
      :autofocus="!createNew"
      class="folder-choice"
      @change="choice = ($event.target as HTMLInputElement).value"
    >
      <wa-radio value="">
        {{ t('folders.none') }}
      </wa-radio>
      <wa-radio
        v-for="folder in folders"
        :key="folder.id"
        :value="folder.id"
      >
        <span class="folder-choice-name">
          <ItemIcon
            :name="folder.icon"
            fallback="folder"
          />
          <span>{{ folder.name }}</span>
        </span>
      </wa-radio>
      <wa-radio
        :value="NEW"
        :disabled="full"
      >
        {{ t('folders.new') }}
      </wa-radio>
    </wa-radio-group>
    <span
      v-if="full"
      class="wa-body-s wa-color-text-quiet"
    >{{ t('folders.maxReached', { max: MAX_FOLDERS }) }}</span>
    <div
      v-if="choice === NEW"
      class="folder-new"
    >
      <FormInput
        ref="field"
        v-model="name"
        name="folder-name"
        :label="t('folders.name')"
        :hint="t('folders.nameHint')"
        :maxlength="MAX_FOLDER_NAME"
        :error="nameError"
        :autofocus="createNew"
        autocomplete="off"
        @keydown.enter="submit"
      />
      <FormField :label="t('folders.icon')">
        <IconPicker
          v-model="icon"
          fallback="folder"
        />
      </FormField>
    </div>

    <template #footer>
      <p
        v-if="general"
        data-dialog-problems
        data-form-error
        role="alert"
        class="folder-problem"
      >
        {{ general }}
      </p>
      <wa-button
        appearance="plain"
        variant="neutral"
        @click="open = false"
      >
        {{ t('common.cancel') }}
      </wa-button>
      <wa-button
        v-if="choice !== before"
        variant="brand"
        :loading="pending"
        @click="submit"
      >
        {{ choice === NEW ? t('folders.createAndMove') : t('folders.moveSubmit') }}
      </wa-button>
    </template>
  </AppDialog>
</template>

<style scoped>
.folder-problem {
  margin: 0;
}

.folder-choice-name {
  display: inline-flex;
  gap: var(--wa-space-xs);
  align-items: center;
  overflow-wrap: anywhere;
}

.folder-choice-name wa-icon {
  flex: none;
}

.folder-new {
  display: flex;
  flex-direction: column;
  gap: var(--wa-space-m);
  margin-block-start: var(--wa-space-m);
  padding-inline-start: var(--wa-space-l);
}
</style>
