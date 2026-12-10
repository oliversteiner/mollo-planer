/**
 * Open state of the dialog «Neues Projekt». The dialog hangs once in the layout (Auftrag 89); the palette,
 * the page «Projekte» and the dashboard open it from here.
 */
export function useProjectCreate() {
  const open = useState<boolean>('project-create', () => false)

  return {
    open,
    show: () => {
      open.value = true
    }
  }
}
