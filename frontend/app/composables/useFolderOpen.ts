/**
 * Which folders of the sidebar are open, remembered by the browser for each person (like useStoredSwitch): folders are open
 * until they are closed, the archive is closed until it is opened.
 */
export const ARCHIVE_ID = 'archive'

export function useFolderOpen(person: () => string | undefined) {
  const key = computed(() => `sidebar-folders-${person() ?? ''}`)
  /** The folders that are not as they are at first. */
  const changed = ref<string[]>([])

  watch(key, (name) => {
    try {
      const stored: unknown = JSON.parse(localStorage.getItem(name) ?? '[]')
      changed.value = Array.isArray(stored) ? stored.filter(entry => typeof entry === 'string') : []
    } catch {
      changed.value = []
    }
  }, { immediate: true })

  function isOpen(id: string): boolean {
    return changed.value.includes(id) === (id === ARCHIVE_ID)
  }

  function setOpen(id: string, open: boolean): void {
    if (isOpen(id) === open) {
      return
    }
    changed.value = changed.value.includes(id) ? changed.value.filter(entry => entry !== id) : [...changed.value, id]

    try {
      localStorage.setItem(key.value, JSON.stringify(changed.value))
    } catch {
      // Storage blocked: keep it for this visit only.
    }
  }

  return { isOpen, setOpen }
}
