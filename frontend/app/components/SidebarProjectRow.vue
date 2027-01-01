<script setup lang="ts">
import type { FolderProject } from '~/utils/project-folders'
import { HELP_FOLDER_ASSIGN } from '~/composables/useProjectFolders'

/**
 * One project of the sidebar: its link, and beside it the menu to move it into a folder (Auftrag 117). With a mouse the
 * menu shows on hover, on focus and at the current project; on touch always.
 */
const props = defineProps<{
  project: FolderProject
  /** The page shown belongs to this project. */
  current: boolean
  /** No room for a new folder (the limit is reached). */
  full?: boolean
  /** Without a menu: an archived project is in no folder. */
  fixed?: boolean
}>()

const emit = defineEmits<{ 'move': [], 'new-folder': [] }>()

const { t } = useI18n()

const menu = computed(() => [
  { label: t('folders.move'), icon: 'folder-open', onSelect: () => emit('move') },
  { label: t('folders.new'), icon: 'folder-plus', disabled: props.full, onSelect: () => emit('new-folder') }
])

/** The link of the page itself has aria-current "page", on a page below it too. */
const to = computed(() => `/projects/${props.project.id}`)
</script>

<template>
  <li
    class="project-row"
    :class="{ 'project-row-current': current }"
  >
    <NuxtLink
      :id="`sidebar-project-${project.id}`"
      :to="to"
      class="project-row-link"
      data-sidebar-row
      :aria-current="current ? 'page' : undefined"
    >
      <ItemIcon
        :name="project.icon"
        fallback="folder"
        class="project-row-icon"
      />
      <span
        class="project-row-name"
        data-sidebar-name
      >{{ project.name }}</span>
    </NuxtLink>
    <span
      v-if="!fixed"
      class="project-row-menu"
      :data-help="current ? HELP_FOLDER_ASSIGN : undefined"
    >
      <ActionMenu
        :items="menu"
        :label="t('folders.projectActions', { name: project.name })"
      />
    </span>
  </li>
</template>

<style scoped>
.project-row {
  display: flex;
  align-items: center;
  margin: 0;
  border-radius: var(--wa-border-radius-m);
  color: var(--wa-color-text-quiet);
  scroll-margin-block: 3rem;
}

.project-row:hover {
  background-color: var(--wa-color-surface-lowered);
  color: var(--wa-color-text-normal);
}

.project-row-current,
.project-row-current:hover {
  background-color: var(--wa-color-surface-lowered);
  color: var(--wa-color-brand-on-quiet);
  font-weight: var(--wa-font-weight-semibold);
}

.project-row-link {
  display: flex;
  flex: 1;
  align-items: center;
  gap: var(--wa-space-xs);
  min-inline-size: 0;
  min-block-size: 2.5rem;
  padding: var(--wa-space-2xs) 0 var(--wa-space-2xs) var(--wa-space-s);
  border-radius: var(--wa-border-radius-m);
  color: inherit;
  text-decoration: none;
}

/* Inside the row: the navigation scrolls and would cut the ring. */
.project-row-link:focus-visible {
  outline: var(--wa-focus-ring);
  outline-offset: calc(-1 * var(--wa-focus-ring-width));
}

.project-row-icon {
  flex: none;
  inline-size: 1.25em;
}

.project-row-name {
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

.project-row-menu {
  display: flex;
  flex: none;
}

.project-row-menu :deep(wa-button)::part(base) {
  padding-inline: var(--wa-space-2xs);
}

/* Inside the button, as with the links: the navigation would cut the ring. */
.project-row-menu :deep(wa-button)::part(base):focus-visible {
  outline-offset: calc(-1 * var(--wa-focus-ring-width));
}

@media (hover: hover) {
  .project-row:not(.project-row-current, :hover, :focus-within) .project-row-menu {
    opacity: 0;
  }
}
</style>
