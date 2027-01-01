<script setup lang="ts">
import { classifyApolloError } from '~/utils/api'
import type { ProjectFolder } from '~/utils/project-folders'

/**
 * The dialogs about folders (Auftrag 117). They hang once in the layout and are built at the first opening; the sidebar
 * and the page «Projekte» open them through useFolderDialogs. Never two at once (R11).
 */
const { t } = useI18n()
const toast = useToast()
const { move, manage, removing, moved } = useFolderDialogs()
const { projects, folders } = useFolderData()
const { assign, remove } = useProjectFolders()

const countOf = (id: string) => projects.value.filter(project => project.folderId === id).length
const folderOf = (id: string) => {
  const folder = projects.value.find(project => project.id === id)?.folderId

  return folders.value.some(entry => entry.id === folder) ? folder! : null
}

// What the dialogs show stays while they close.
const moving = shallowRef(move.value)
const managing = shallowRef(manage.value)
const doomed = shallowRef(removing.value)
watch(move, value => moving.value = value ?? moving.value, { flush: 'sync' })
watch(manage, value => managing.value = value ?? managing.value, { flush: 'sync' })
/** Counted when the dialog opens: after deleting, the list is new before the dialog has closed. */
const doomedCount = ref(doomed.value ? countOf(doomed.value.id) : 0)
watch(removing, (value) => {
  if (value) {
    doomed.value = value
    doomedCount.value = countOf(value.id)
  }
}, { flush: 'sync' })

const moveOpen = computed({
  get: () => move.value !== null,
  set: (open) => {
    if (!open) {
      move.value = null
    }
  }
})
const manageOpen = computed({
  get: () => manage.value !== null,
  set: (open) => {
    if (!open) {
      manage.value = null
    }
  }
})

/** Where the focus goes once the dialog has closed (the first one that can be seen): the menu that opened it may be gone. */
const focusNext = ref<string[]>([])

function visible(selector: string): HTMLElement | undefined {
  const element = document.querySelector<HTMLElement>(selector)

  return element?.checkVisibility?.() ? element : undefined
}

function afterHide(event: Event): void {
  const wanted = focusNext.value

  if (event.target !== event.currentTarget) {
    return
  }
  focusNext.value = []

  if (wanted.length) {
    focusFirst(wanted)

    return
  }
  // wa-dialog gives the focus back to what opened it, a moment later; a folder that was deleted took its menu with it.
  setTimeout(() => {
    if (document.activeElement === document.body) {
      focusFirst(['#sidebar-projects-heading', 'main h1'])
    }
  }, 50)
}

function focusFirst(selectors: readonly string[]): void {
  const element = selectors.map(visible).find(Boolean)

  if (element) {
    if (/^H\d$/.test(element.tagName)) {
      element.tabIndex = -1
    }
    element.scrollIntoView({ block: 'nearest' })
    void focusWhenReady(element)
  }
}

/** The place of the project before the dialog changes it, for «Rückgängig». */
const before = ref<string | null>(null)
watch(move, (value) => {
  if (value) {
    before.value = folderOf(value.project.id)
  }
}, { immediate: true })

function onMoved(folder: ProjectFolder | null): void {
  const { project, from } = moving.value!
  const back = before.value

  moved.value = project.id
  // With a filter on the page the card may be gone; in the closed navigation of a narrow screen the row is not visible.
  focusNext.value = from === 'page' ? [`#project-card-${project.id}`, '#projects-filter'] : [`#sidebar-project-${project.id}`]
  toast.add({
    title: folder ? t('folders.moved', { project: project.name, folder: folder.name }) : t('folders.movedOut', { project: project.name }),
    color: 'success',
    action: {
      label: t('folders.undo'),
      run: () => assign(project.id, back).then(() => {
        moved.value = project.id
      }).catch((error: unknown) => {
        // The api plugin reports everything except a refused value: here the folder from before is gone.
        const message = Object.values(classifyApolloError(error).fields).flat().join(' ')

        if (message) {
          toast.add({ title: message, color: 'error' })
        }
      })
    }
  })
}

async function destroy(): Promise<void> {
  await remove(doomed.value!.id)
  focusNext.value = ['#sidebar-projects-heading', 'main h1']
}
</script>

<template>
  <ProjectFolderDialog
    v-if="moving"
    v-model:open="moveOpen"
    :project="moving.project"
    :current="folderOf(moving.project.id)"
    :folders="folders"
    :create-new="moving.createNew"
    @moved="onMoved"
    @wa-after-hide="afterHide"
  />
  <ProjectFolderManager
    v-if="managing"
    v-model:open="manageOpen"
    :folders="folders"
    :count-of="countOf"
    :focus="managing.focus"
    @wa-after-hide="afterHide"
  />
  <ConfirmModal
    v-if="doomed"
    :open="removing !== null"
    :title="t('folders.deleteTitle', { name: doomed.name })"
    :description="t('folders.deleteText', { count: doomedCount }, doomedCount)"
    :confirm-label="t('folders.delete')"
    :action="destroy"
    @close="removing = null"
    @wa-after-hide="afterHide"
  />
</template>
