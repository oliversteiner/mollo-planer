<script setup lang="ts">
import type { FolderProject, ProjectFolder } from '~/utils/project-folders'

/**
 * A folder of the sidebar (Auftrag 117): a button that opens and closes it, its menu and its projects. Not wa-details: the
 * menu would be a button inside a button. The archive looks the same, without a menu.
 */
const props = defineProps<{
  folder: ProjectFolder
  projects: readonly FolderProject[]
  /** The id of the project of the page. */
  currentId?: string
  archive?: boolean
  /** No room for a new folder (the limit is reached). */
  full?: boolean
}>()

const open = defineModel<boolean>('open', { default: false })

const emit = defineEmits<{
  'edit': []
  'delete': []
  'move': [project: FolderProject]
  'new-folder': [project: FolderProject]
}>()

const { t } = useI18n()

const menu = computed(() => [
  { label: t('folders.edit'), icon: 'pen', onSelect: () => emit('edit') },
  { label: t('folders.deleteMenu'), icon: 'trash', color: 'error' as const, onSelect: () => emit('delete') }
])

/** Closed, the folder itself is marked, so the current project can be found. */
const holdsCurrent = computed(() => !open.value && props.projects.some(project => project.id === props.currentId))

const spoken = computed(() => [
  '',
  t('folders.count', { count: props.projects.length }, props.projects.length),
  ...(holdsCurrent.value ? [t('folders.holdsCurrent')] : [])
].join(', '))
</script>

<template>
  <div
    data-sidebar-group
    class="folder"
  >
    <h3
      class="folder-head"
      :class="{ 'folder-head-current': holdsCurrent }"
    >
      <button
        :id="`sidebar-folder-${folder.id}`"
        type="button"
        class="folder-toggle"
        data-sidebar-row
        :data-sidebar-folder="folder.id"
        :aria-expanded="open"
        :aria-controls="`sidebar-folder-${folder.id}-list`"
        @click="open = !open"
      >
        <wa-icon
          name="chevron-right"
          class="folder-chevron"
        ></wa-icon>
        <ItemIcon
          :name="folder.icon"
          :fallback="open ? 'folder-open' : 'folder'"
          class="folder-icon"
        />
        <span
          class="folder-name"
          data-sidebar-name
        >{{ folder.name }}</span>
        <span class="wa-visually-hidden">{{ spoken }}</span>
        <wa-badge
          v-if="!open"
          pill
          appearance="outlined"
          variant="neutral"
          class="folder-count"
          aria-hidden="true"
        >
          {{ projects.length }}
        </wa-badge>
      </button>
      <span
        v-if="!archive"
        class="folder-menu"
      >
        <ActionMenu
          :items="menu"
          :label="t('folders.folderActions', { name: folder.name })"
        />
      </span>
    </h3>
    <div
      :id="`sidebar-folder-${folder.id}-list`"
      class="folder-list"
      :hidden="!open"
    >
      <ul
        v-if="open && projects.length"
        class="folder-projects"
      >
        <SidebarProjectRow
          v-for="project in projects"
          :key="project.id"
          :project="project"
          :current="project.id === currentId"
          :fixed="archive"
          :full="full"
          @move="emit('move', project)"
          @new-folder="emit('new-folder', project)"
        />
      </ul>
      <p
        v-else-if="!projects.length"
        class="folder-empty"
      >
        {{ t('folders.empty') }}
      </p>
    </div>
  </div>
</template>

<style scoped>
.folder-head {
  display: flex;
  align-items: center;
  margin: 0;
  border-radius: var(--wa-border-radius-m);
  color: var(--wa-color-text-quiet);
  font-size: inherit;
  font-weight: inherit;
  line-height: inherit;
}

.folder-head:hover {
  background-color: var(--wa-color-surface-lowered);
  color: var(--wa-color-text-normal);
}

.folder-head-current,
.folder-head-current:hover {
  color: var(--wa-color-brand-on-quiet);
  font-weight: var(--wa-font-weight-semibold);
}

.folder-toggle {
  display: flex;
  flex: 1;
  align-items: center;
  gap: var(--wa-space-xs);
  min-inline-size: 0;
  min-block-size: 2.5rem;
  padding: var(--wa-space-2xs) 0 var(--wa-space-2xs) var(--wa-space-2xs);
  border: none;
  border-radius: var(--wa-border-radius-m);
  background: none;
  color: inherit;
  font: inherit;
  text-align: start;
  white-space: normal;
  cursor: pointer;
}

.folder-toggle:focus-visible {
  outline: var(--wa-focus-ring);
  outline-offset: calc(-1 * var(--wa-focus-ring-width));
}

.folder-toggle wa-icon {
  margin: 0;
}

.folder-chevron {
  flex: none;
  inline-size: 1em;
  font-size: 0.75em;
  transition: transform 150ms ease;
}

[aria-expanded='true'] > .folder-chevron {
  transform: rotate(90deg);
}

@media (prefers-reduced-motion: reduce) {
  .folder-chevron {
    transition: none;
  }
}

.folder-icon {
  flex: none;
  inline-size: 1.25em;
}

.folder-name {
  flex: 1;
  display: -webkit-box;
  overflow: hidden;
  min-inline-size: 0;
  line-height: var(--wa-line-height-condensed);
  hyphens: auto;
  hyphenate-limit-chars: 12 5 5;
  overflow-wrap: anywhere;
  -webkit-box-orient: vertical;
  -webkit-line-clamp: 2;
}

.folder-count {
  flex: none;
}

.folder-menu {
  display: flex;
  flex: none;
}

.folder-menu :deep(wa-button)::part(base) {
  padding-inline: var(--wa-space-2xs);
}

/* Inside the button, as with the links: the navigation would cut the ring. */
.folder-menu :deep(wa-button)::part(base):focus-visible {
  outline-offset: calc(-1 * var(--wa-focus-ring-width));
}

@media (hover: hover) {
  .folder-head:not(:hover, :focus-within) .folder-menu {
    opacity: 0;
  }
}

/* The projects stand one step in, on a guide line under the arrow. */
.folder-list {
  margin-inline-start: calc(var(--wa-space-2xs) + 0.375em);
  padding-inline-start: var(--wa-space-2xs);
  border-inline-start: var(--wa-border-width-s) solid var(--wa-color-surface-border);
}

.folder-projects {
  display: flex;
  flex-direction: column;
  gap: var(--wa-space-3xs);
  margin: 0;
  padding: 0;
  list-style: none;
}

.folder-empty {
  margin: 0;
  padding: var(--wa-space-2xs) var(--wa-space-s);
  color: var(--wa-color-text-quiet);
  font-size: var(--wa-font-size-s);
}
</style>
