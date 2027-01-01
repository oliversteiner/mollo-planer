/**
 * The areas Zen starts with (docs/zen-modus.md §4.4). Content areas are the pages with work in them; which these are, the app
 * says (registerZenAreas). Zen starts with the page the person is on if it is a content area; on any other page with the
 * content area last visited on this device (cookie `zen_area`), and without one with the fallback of the app.
 */
export interface ZenAreas {
  /** Paths of the content areas. */
  content: readonly RegExp[]
  /** Pages Zen stays on without remembering them, for example the help (it is read, not left). */
  stay?: readonly RegExp[]
  /** Where Zen starts when the page is no content area and none is remembered. */
  fallback: string
  /** What is remembered of a content area, when it is not the path itself. */
  remember?: (path: string) => string
}

/** What only the running app knows about a path. */
export interface ZenAreaGuide {
  /** Whether the person may see it (the right of the page, the project exists for them). */
  allowed: (path: string) => boolean
  /** Its name in the search: «Website-Relaunch, Kanban». */
  label: (path: string) => string
}

/** A path without query and trailing slash. */
export function cleanPath(path: string): string {
  const bare = (path.split(/[?#]/)[0] ?? '').replace(/\/+$/, '')

  return bare === '' ? '/' : bare
}

export function isContentArea(areas: ZenAreas, path: string): boolean {
  const clean = cleanPath(path)

  return areas.content.some(pattern => pattern.test(clean))
}

/**
 * @param areas  The areas of the app
 * @param current  The path of the page now
 * @param remembered  The path in the cookie `zen_area`, if any
 * @param allowed  Whether the person may see a path
 */
export function chooseZenArea(areas: ZenAreas, current: string, remembered: string | null | undefined, allowed: (path: string) => boolean): string {
  const here = cleanPath(current)

  if (isContentArea(areas, here) || areas.stay?.some(pattern => pattern.test(here))) {
    return here
  }

  if (remembered && isContentArea(areas, remembered) && allowed(cleanPath(remembered))) {
    return cleanPath(remembered)
  }

  return areas.fallback
}

/** What is remembered of a content area (cookie `zen_area`). */
export function rememberedArea(areas: ZenAreas, path: string): string {
  const clean = cleanPath(path)

  return areas.remember?.(clean) ?? clean
}
