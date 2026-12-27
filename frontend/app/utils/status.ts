/**
 * The icon of a status, on the head and the tab of a board column (docs/ux-kanban.md §5.2). The colours that belong to
 * it are in assets/css/status.css; badge, card and board share both.
 */
export const STATUS_ICONS = {
  IDEA: 'lightbulb',
  PLANNED: 'calendar',
  OPEN: 'circle',
  IN_PROGRESS: 'circle-half-stroke',
  REVIEW: 'eye',
  DONE: 'circle-check'
} as const
