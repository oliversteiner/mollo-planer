<script setup lang="ts">
import type { FolderRow, ProjectFolder } from '~/utils/project-folders'
import { folderChanges, folderNameProblem, folderRows, MAX_FOLDER_NAME, MAX_FOLDERS } from '~/utils/project-folders'

/**
 * «Ordner verwalten» (Auftrag 117): names, icons, order, new folders and deleting, saved together. The bin only marks a
 * folder; the row then says what happens to its projects, and «Behalten» takes it back (R2).
 */
const props = defineProps<{
  folders: readonly ProjectFolder[]
  /** How many projects are in a folder. */
  countOf: (folderId: string) => number
  /** The folder whose name takes the focus, or "new" for a new row. */
  focus?: string
}>()

const open = defineModel<boolean>('open', { default: false })

const emit = defineEmits<{ saved: [] }>()

const { t } = useI18n()
const { save } = useProjectFolders()
const { errors, pending, run } = useGraphqlForm()

const rows = ref<FolderRow[]>([])
const saved = ref('')
const tried = ref(false)
/** How many projects a marked folder had: after saving the list is new before the dialog has closed. */
const counts = ref<Record<string, number>>({})
const list = useTemplateRef<HTMLElement>('list')
let fresh = 0

function newRow(): FolderRow {
  return { uid: `new-${++fresh}`, name: '', icon: null, removed: false }
}

watch(open, (isOpen) => {
  if (isOpen) {
    rows.value = folderRows(props.folders)
    saved.value = JSON.stringify(folderChanges(rows.value))
    tried.value = false
    errors.value = {}

    if (props.focus === 'new' && rows.value.length < MAX_FOLDERS) {
      rows.value.push(newRow())
    }
  }
}, { immediate: true })

const dirty = computed(() => JSON.stringify(folderChanges(rows.value)) !== saved.value)
const kept = computed(() => rows.value.filter(row => !row.removed))

/** The field that takes the focus when the dialog opens. */
function takesFocus(row: FolderRow): boolean {
  return props.focus === 'new' ? !row.id : row.id === props.focus
}

function focusIn(uid: string, selector: string): void {
  void nextTick(() => focusWhenReady(list.value?.querySelector<HTMLElement>(`[data-folder-row="${uid}"] ${selector}`)))
}

function add(): void {
  const row = newRow()
  rows.value.push(row)
  focusIn(row.uid, 'wa-input')
}

/** The row moves in the page and its button loses the focus; at the end of the list the other direction takes it. */
function shift(index: number, by: -1 | 1): void {
  const [row] = rows.value.splice(index, 1)
  const target = index + by
  rows.value.splice(target, 0, row!)
  const atEnd = target === 0 || target === rows.value.length - 1
  focusIn(row!.uid, `[data-shift="${atEnd ? -by : by}"]`)
}

function remove(row: FolderRow, index: number): void {
  if (row.id) {
    counts.value[row.id] = props.countOf(row.id)
    row.removed = true
    focusIn(row.uid, '[data-keep]')

    return
  }
  rows.value = rows.value.filter(entry => entry.uid !== row.uid)
  const neighbour = rows.value[index] ?? rows.value[index - 1]

  if (neighbour) {
    focusIn(neighbour.uid, neighbour.removed ? '[data-keep]' : '[data-remove]')
  } else {
    void focusWhenReady(adder.value)
  }
}

const adder = useTemplateRef<HTMLElement>('adder')

function keep(row: FolderRow): void {
  row.removed = false
  focusIn(row.uid, '[data-remove]')
}

function problemOf(row: FolderRow): string | null {
  return folderNameProblem(row.name, kept.value.filter(other => other.uid !== row.uid).map(other => other.name))
}

function errorOf(row: FolderRow): string | undefined {
  const problem = tried.value ? problemOf(row) : null

  return problem ? t(`folders.${problem}`) : errors.value[`folders.${kept.value.indexOf(row)}.name`]
}

/** A message of the server that belongs to no field: the limit, or a folder deleted in another window. */
const general = computed(() => Object.entries(errors.value).filter(([key]) => !key.endsWith('.name')).map(([, message]) => message).join(' '))

async function submit(): Promise<void> {
  // The Enter key comes here too: not twice, and not without a change.
  if (pending.value || !dirty.value) {
    return
  }
  tried.value = true
  const wrong = kept.value.find(row => problemOf(row))

  if (wrong) {
    focusIn(wrong.uid, 'wa-input')

    return
  }

  if (await run(async () => {
    await save(rows.value)

    return true
  })) {
    open.value = false
    emit('saved')
  }
}

function shown(row: FolderRow): string {
  return row.name.trim() || t('folders.unnamed')
}
</script>

<template>
  <AppDialog
    v-model:open="open"
    :label="t('folders.manageTitle')"
    :description="t('folders.manageHint')"
    class="folder-manager"
  >
    <ol
      v-if="rows.length"
      ref="list"
      class="folder-rows"
    >
      <li
        v-for="(row, index) in rows"
        :key="row.uid"
        :data-folder-row="row.uid"
        class="folder-row"
      >
        <template v-if="row.removed">
          <p class="folder-row-gone">
            {{ t('folders.willDelete', { name: row.name, count: counts[row.id!] ?? 0 }, counts[row.id!] ?? 0) }}
          </p>
          <wa-button
            data-keep
            appearance="outlined"
            variant="neutral"
            size="s"
            @click="keep(row)"
          >
            {{ t('folders.keep') }}
          </wa-button>
        </template>
        <template v-else>
          <IconPicker
            v-model="row.icon"
            fallback="folder"
            compact
            :label="t('folders.iconFor', { name: shown(row) })"
            class="folder-row-icon"
          />
          <FormInput
            v-model="row.name"
            :label="t('folders.nameFor', { name: shown(row) })"
            hide-label
            :placeholder="t('folders.name')"
            :maxlength="MAX_FOLDER_NAME"
            :error="errorOf(row)"
            :autofocus="takesFocus(row)"
            autocomplete="off"
            class="folder-row-name"
            @keydown.enter="submit"
          />
          <span class="folder-row-tools">
            <wa-button
              data-shift="-1"
              appearance="plain"
              variant="neutral"
              size="s"
              :disabled="index === 0"
              @click="shift(index, -1)"
            >
              <wa-icon
                name="arrow-up"
                :label="t('folders.up', { name: shown(row) })"
              ></wa-icon>
            </wa-button>
            <wa-button
              data-shift="1"
              appearance="plain"
              variant="neutral"
              size="s"
              :disabled="index === rows.length - 1"
              @click="shift(index, 1)"
            >
              <wa-icon
                name="arrow-down"
                :label="t('folders.down', { name: shown(row) })"
              ></wa-icon>
            </wa-button>
            <wa-button
              data-remove
              appearance="plain"
              variant="danger"
              size="s"
              @click="remove(row, index)"
            >
              <wa-icon
                name="trash"
                :label="t('folders.remove', { name: shown(row) })"
              ></wa-icon>
            </wa-button>
          </span>
        </template>
      </li>
    </ol>
    <wa-button
      v-if="kept.length < MAX_FOLDERS"
      ref="adder"
      appearance="outlined"
      variant="neutral"
      size="s"
      @click="add"
    >
      <wa-icon
        slot="start"
        name="plus"
      ></wa-icon>
      {{ t('folders.add') }}
    </wa-button>
    <span
      v-else
      class="wa-body-s wa-color-text-quiet"
    >{{ t('folders.maxReached', { max: MAX_FOLDERS }) }}</span>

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
        {{ dirty ? t('common.cancel') : t('folders.close') }}
      </wa-button>
      <wa-button
        v-if="dirty"
        variant="brand"
        :loading="pending"
        @click="submit"
      >
        {{ t('common.save') }}
      </wa-button>
    </template>
  </AppDialog>
</template>

<style scoped>
.folder-manager {
  --width: 36rem;
}

.folder-rows {
  display: flex;
  flex-direction: column;
  gap: var(--wa-space-s);
  margin: 0 0 var(--wa-space-m);
  padding: 0;
  list-style: none;
}

.folder-row {
  display: flex;
  flex-wrap: wrap;
  gap: var(--wa-space-xs);
  align-items: center;
  margin: 0;
}

.folder-row-name {
  flex: 1 1 10rem;
}

/* The open panel of the picker takes a row of its own. */
.folder-row-icon:has([role='group']) {
  flex-basis: 100%;
}

.folder-row-tools {
  display: flex;
  flex: none;
}

.folder-row-gone {
  flex: 1;
  margin: 0;
  color: var(--wa-color-text-quiet);
}

.folder-problem {
  margin: 0;
}
</style>
