<script setup lang="ts">
import { ARCHIVE_ID } from '~/composables/useFolderOpen'
import type { FolderMove } from '~/composables/useProjectFolders'
import { HELP_FOLDER_CREATE } from '~/composables/useProjectFolders'
import type { FolderProject } from '~/utils/project-folders'
import { MAX_FOLDERS, sidebarGroups } from '~/utils/project-folders'
import { sortByName } from '~/utils/project-filter'

/**
 * Sidebar category "Projects" (Auftrag 117): the projects without a folder, the own folders in their order, and the archive
 * at the end; everything alphabetical inside. The project of the current page is marked, its folder opens when the page
 * is entered, and it scrolls into view. Only the navigation around it scrolls, never this list.
 */
const { t } = useI18n()
const route = useRoute()
const { viewer } = useViewer()
const { projects, archived, folders, loaded, loading } = useFolderData('cache-and-network')
const { move, manage, removing, moved } = useFolderDialogs()
const { isOpen, setOpen } = useFolderOpen(() => viewer.value?.id)

const groups = computed(() => sidebarGroups(projects.value, folders.value))
const archive = computed(() => sortByName<FolderProject>(archived.value))
const currentId = computed(() => /^\/projects\/(\d+)/.exec(route.path)?.[1])

const root = useTemplateRef<HTMLElement>('root')

function folderOf(id: string): string | undefined {
  return archive.value.some(project => project.id === id)
    ? ARCHIVE_ID
    : groups.value.groups.find(group => group.projects.some(project => project.id === id))?.folder.id
}

/** Opens the folder of a project and scrolls to it. */
async function reveal(id: string): Promise<void> {
  const folder = folderOf(id)

  if (folder) {
    setOpen(folder, true)
  }
  await nextTick()
  scrollTo(id)
}

function scrollTo(id: string): void {
  document.getElementById(`sidebar-project-${id}`)?.closest('li')?.scrollIntoView?.({ block: 'nearest' })
}

/** Once per visit of a project, as soon as it is in the list (a new one comes a moment later): then it may be closed again. */
const revealed = ref<string>()
const listed = computed(() => [...projects.value, ...archived.value].some(project => project.id === currentId.value))
watch([currentId, listed], ([id, isListed]) => {
  if (!id) {
    revealed.value = undefined
  } else if (isListed && revealed.value !== id) {
    revealed.value = id
    void reveal(id)
  }
}, { immediate: true, flush: 'post' })

watch(moved, (id) => {
  if (id) {
    moved.value = null
    void reveal(id)
  }
})

/**
 * In the closed navigation of a narrow screen, and in Zen, the list has no size and nothing can scroll: as soon as it
 * shows, the current project comes into view.
 */
let wasHidden = false
const observer = typeof ResizeObserver === 'undefined'
  ? undefined
  : new ResizeObserver(([entry]) => {
      const hidden = !entry?.contentRect.height

      if (wasHidden && !hidden && currentId.value) {
        scrollTo(currentId.value)
      }
      wasHidden = hidden
    })
onMounted(() => root.value && observer?.observe(root.value))
onBeforeUnmount(() => observer?.disconnect())

const full = computed(() => folders.value.length >= MAX_FOLDERS)
const menu = computed(() => [
  { label: t('folders.new'), icon: 'folder-plus', disabled: full.value, onSelect: () => leave(() => manage.value = { focus: 'new' }) },
  ...(folders.value.length ? [{ label: t('folders.manage'), icon: 'sliders', onSelect: () => leave(() => manage.value = {}) }] : [])
])

function openMove(project: FolderProject, createNew: boolean): void {
  const request: FolderMove = { project: { id: project.id, name: project.name }, createNew, from: 'sidebar' }
  leave(() => move.value = request)
}

/** On a narrow screen the navigation is a drawer: it closes first, so no dialog lies on top of it (R11). */
function leave(open: () => void): void {
  const page = root.value?.closest<HTMLElement & { navOpen?: boolean, view?: string, hideNavigation: () => void }>('wa-page')

  if (!page?.navOpen || page.view !== 'mobile') {
    open()

    return
  }
  const onHidden = (event: Event) => {
    // The menu that was used reports its own hiding too.
    if (event.target === page) {
      page.removeEventListener('wa-after-hide', onHidden)
      open()
    }
  }
  page.addEventListener('wa-after-hide', onHidden)
  page.hideNavigation()
}

/** Up, down, Home and End go through the visible rows; right and left open and close a folder. */
function onKey(event: KeyboardEvent): void {
  const row = (event.target as HTMLElement).closest<HTMLElement>('[data-sidebar-row]')

  if (!row || event.altKey || event.ctrlKey || event.metaKey || event.shiftKey) {
    return
  }
  const rows = [...root.value!.querySelectorAll<HTMLElement>('[data-sidebar-row]')]
  const at = rows.indexOf(row)
  const folder = row.dataset.sidebarFolder
  const steps: Record<string, () => HTMLElement | undefined> = {
    ArrowDown: () => rows[at + 1] ?? row,
    ArrowUp: () => rows[at - 1] ?? row,
    Home: () => rows[0],
    End: () => rows.at(-1),
    ArrowRight: () => {
      if (!folder) {
        return undefined
      }
      if (!isOpen(folder)) {
        setOpen(folder, true)

        return row
      }

      return rows[at + 1]?.closest('[data-sidebar-group]') === row.closest('[data-sidebar-group]') ? rows[at + 1] : row
    },
    ArrowLeft: () => {
      if (folder) {
        setOpen(folder, false)

        return row
      }

      return row.closest('[data-sidebar-group]')?.querySelector<HTMLElement>('[data-sidebar-folder]') ?? undefined
    }
  }
  const next = steps[event.key]?.()

  if (next) {
    event.preventDefault()
    next.focus()
  }
}

/** One tooltip for all names (as in the icon picker); it shows only for a name that is cut. */
const tip = ref<(HTMLElement & { for: string | null, open: boolean }) | null>(null)
const tipText = ref('')

function showTip(event: Event): void {
  const row = (event.target as HTMLElement).closest<HTMLElement>('[data-sidebar-row]')
  const name = row?.querySelector<HTMLElement>('[data-sidebar-name]')

  if (!row || !name || !tip.value || name.scrollHeight <= name.clientHeight + 1) {
    hideTip()

    return
  }
  tipText.value = name.textContent ?? ''
  tip.value.for = row.id
  tip.value.open = true
}

function hideTip(): void {
  if (tip.value) {
    tip.value.open = false
  }
}
</script>

<template>
  <nav
    ref="root"
    class="sidebar-projects"
    :aria-label="t('nav.projects')"
    @keydown="onKey"
    @pointerover="showTip"
    @focusin="showTip"
    @pointerleave="hideTip"
    @focusout="hideTip"
  >
    <div class="sidebar-top">
      <h2
        id="sidebar-projects-heading"
        tabindex="-1"
        class="sidebar-heading"
      >
        {{ t('nav.projects') }}
      </h2>
      <span
        v-if="loaded"
        class="sidebar-menu"
        :data-help="HELP_FOLDER_CREATE"
      >
        <ActionMenu
          :items="menu"
          :label="t('folders.actions')"
        />
      </span>
    </div>

    <ul
      v-if="groups.loose.length"
      class="sidebar-project-list"
    >
      <SidebarProjectRow
        v-for="project in groups.loose"
        :key="project.id"
        :project="project"
        :current="project.id === currentId"
        :full="full"
        @move="openMove(project, false)"
        @new-folder="openMove(project, true)"
      />
    </ul>
    <p
      v-else-if="!loading && !projects.length"
      class="sidebar-empty"
    >
      {{ t('projects.none') }}
    </p>

    <SidebarProjectFolder
      v-for="{ folder, projects: inside } in groups.groups"
      :key="folder.id"
      :folder="folder"
      :projects="inside"
      :current-id="currentId"
      :open="isOpen(folder.id)"
      :full="full"
      @update:open="setOpen(folder.id, $event)"
      @edit="leave(() => manage = { focus: folder.id })"
      @delete="leave(() => removing = folder)"
      @move="openMove($event, false)"
      @new-folder="openMove($event, true)"
    />
    <SidebarProjectFolder
      v-if="archive.length"
      :folder="{ id: ARCHIVE_ID, name: t('projects.archive.title'), icon: 'box-archive' }"
      :projects="archive"
      :current-id="currentId"
      :open="isOpen(ARCHIVE_ID)"
      archive
      @update:open="setOpen(ARCHIVE_ID, $event)"
    />

    <wa-tooltip
      ref="tip"
      trigger="manual"
      placement="right"
    >
      {{ tipText }}
    </wa-tooltip>
  </nav>
</template>

<style scoped>
.sidebar-projects {
  display: flex;
  flex-direction: column;
  gap: var(--wa-space-3xs);
  min-inline-size: 0;
}

.sidebar-top {
  display: flex;
  align-items: center;
  justify-content: space-between;
}

.sidebar-heading {
  margin: 0;
  padding: 0 var(--wa-space-s);
  color: var(--wa-color-text-quiet);
  font-size: var(--wa-font-size-xs);
  font-weight: var(--wa-font-weight-semibold);
  letter-spacing: 0.05em;
  text-transform: uppercase;
}

.sidebar-menu {
  display: flex;
  flex: none;
}

.sidebar-menu :deep(wa-button)::part(base) {
  padding-inline: var(--wa-space-2xs);
}

/* Inside the button, as with the links: the navigation would cut the ring. */
.sidebar-menu :deep(wa-button)::part(base):focus-visible {
  outline-offset: calc(-1 * var(--wa-focus-ring-width));
}

.sidebar-project-list {
  display: flex;
  flex-direction: column;
  gap: var(--wa-space-3xs);
  margin: 0;
  padding: 0;
  list-style: none;
}

.sidebar-empty {
  margin: 0;
  padding-inline: var(--wa-space-s);
  color: var(--wa-color-text-quiet);
  font-size: var(--wa-font-size-s);
}
</style>
