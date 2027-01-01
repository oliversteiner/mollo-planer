import type { Page } from '@playwright/test'

/**
 * Keyboard and focus measured in the page (Auftrag 98, k-265). Web Awesome draws its controls in shadow roots: the
 * element that really has the focus is found through shadowRoot.activeElement down to the innermost one, and its ring
 * may be drawn by that element or by a wrapper around it (:focus-within), so the wrappers are looked at too.
 */

export interface FocusRing {
  /** Where the ring is drawn: the element itself or a wrapper (tag and part or class). */
  on: string
  kind: 'outline' | 'box-shadow' | 'none'
  /** Thickness in CSS pixels: the thinnest side of the pixels that change with the focus by at least 3:1. */
  width: number
  /** The strongest change of a pixel between focused and not focused (contrast ratio). */
  contrast: number
  /** The contrast from the computed colours of the ring found in the styles (for comparison only). */
  styleContrast: number
  /** Thickness on each side (top, right, bottom, left) in pixels; 0 is a side that does not show (cut off). */
  sides?: [number, number, number, number]
}

interface MeasuredRing {
  on: string
  kind: 'outline' | 'box-shadow' | 'none'
  width: number
  contrast: number
  box: { x: number, y: number, width: number, height: number }
  offset: number
  inset: boolean
}

export interface TabStop {
  /** Stable key of the stop: the path from the document through the shadow roots. */
  key: string
  role: string
  name: string
  /** The element in the light DOM that holds the stop (the outermost host). */
  host: string
  top: number
  left: number
  width: number
  height: number
  /** Nothing to see: no size, hidden, transparent, or outside the page. */
  invisible: boolean
  /** Fully covered by a fixed or sticky bar (WCAG 2.4.11). */
  obscured: boolean
  light?: FocusRing
  dark?: FocusRing
  /** The ring was measured on an earlier page (the same element of the layout). */
  cached?: boolean
}

/**
 * Runs in the page. Everything the measures need lives inside this one function, because Playwright sends it to the
 * browser as text: nothing from the module around it is in scope there.
 */
function inPage(mode: string): unknown {
  const deepActive = (): Element | null => {
    let element: Element | null = document.activeElement

    while (element?.shadowRoot?.activeElement) {
      element = element.shadowRoot.activeElement
    }

    return element === document.body ? null : element
  }

  /** The parent across shadow boundaries (and from a slotted element to its slot is not needed: rings are drawn by ancestors). */
  const parentOf = (element: Element): Element | null => {
    if (element.parentElement) {
      return element.parentElement
    }

    const root = element.getRootNode()

    return root instanceof ShadowRoot ? root.host : null
  }

  const lightHost = (element: Element): Element => {
    let current = element

    for (let root = current.getRootNode(); root instanceof ShadowRoot; root = current.getRootNode()) {
      current = root.host
    }

    return current
  }

  const describe = (element: Element): string => {
    const id = element.id ? `#${element.id}` : ''
    const part = element.getAttribute('part') ? `[part=${element.getAttribute('part')}]` : ''
    const cls = !id && !part && typeof element.className === 'string' && element.className.trim() ? `.${element.className.trim().split(/\s+/).slice(0, 2).join('.')}` : ''

    return `${element.tagName.toLowerCase()}${id}${part}${cls}`
  }

  const text = (value: string | null | undefined): string => (value ?? '').replace(/\s+/g, ' ').trim().slice(0, 80)

  const nameOf = (element: Element): string => {
    const host = lightHost(element)

    for (const candidate of [element, host]) {
      const label = candidate.getAttribute('aria-label') ?? candidate.getAttribute('label')

      if (label) {
        return text(label)
      }

      const labelledBy = candidate.getAttribute('aria-labelledby')

      if (labelledBy) {
        const root = candidate.getRootNode() as Document | ShadowRoot
        const joined = labelledBy.split(/\s+/).map(id => root.getElementById?.(id)?.textContent ?? '').join(' ')

        if (text(joined)) {
          return text(joined)
        }
      }
    }

    if (element instanceof HTMLInputElement || element instanceof HTMLTextAreaElement || element instanceof HTMLSelectElement) {
      const label = element.labels?.[0]?.textContent

      if (text(label)) {
        return text(label)
      }

      if (!(element instanceof HTMLSelectElement) && element.placeholder) {
        return text(element.placeholder)
      }
    }

    // A button with a symbol: the label of the icon is its name (Auftrag 151, T1).
    const icon = host.matches('wa-button') ? host.querySelector(':scope > wa-icon[aria-label]') : null

    if (icon) {
      return text(icon.getAttribute('aria-label'))
    }

    // A link or button of the shadow root itself (the skip link of wa-page) has its own text; a control that only
    // slots its text (wa-button) has none and takes the text of the host.
    return text(element.textContent) || text(host.textContent) || text(host.getAttribute('title'))
  }

  const roleOf = (element: Element): string => {
    const host = lightHost(element)
    const explicit = element.getAttribute('role') ?? (host !== element ? host.getAttribute('role') : null)

    if (explicit) {
      return explicit
    }

    const tag = host.tagName.toLowerCase()
    const map: Record<string, string> = {
      'a': 'link', 'button': 'button', 'select': 'combobox', 'textarea': 'textbox', 'wa-button': 'button',
      'wa-input': 'textbox', 'wa-textarea': 'textbox', 'wa-select': 'combobox', 'wa-checkbox': 'checkbox',
      'wa-switch': 'switch', 'wa-radio': 'radio', 'wa-tab': 'tab', 'wa-dropdown-item': 'menuitem',
      'wa-color-picker': 'button', 'wa-details': 'group', 'wa-copy-button': 'button', 'wa-slider': 'slider'
    }

    if (tag === 'input') {
      return ['checkbox', 'radio'].includes((host as HTMLInputElement).type) ? (host as HTMLInputElement).type : 'textbox'
    }

    if (map[tag]) {
      return map[tag]
    }

    const inner = element.tagName.toLowerCase()

    return map[inner] ?? ((element as HTMLElement).isContentEditable ? 'textbox' : inner)
  }

  const keyOf = (element: Element): string => {
    const parts: string[] = []
    let current: Element | null = element

    while (current) {
      const parent: Element | null = current.parentElement
      const siblings = parent ? Array.from(parent.children) : Array.from((current.getRootNode() as ShadowRoot | Document).children ?? [])
      parts.unshift(`${current.tagName.toLowerCase()}:${siblings.indexOf(current)}`)
      current = parent ?? (current.getRootNode() instanceof ShadowRoot ? (current.getRootNode() as ShadowRoot).host : null)

      if (!parent && current) {
        parts.unshift('#shadow')
      }
    }

    return parts.join('/')
  }

  // ─── Colours ─────────────────────────────────────────────────

  const canvas = document.createElement('canvas').getContext('2d')!
  const rgba = (colour: string): [number, number, number, number] => {
    // Modern colours (oklch, color-mix) come back from getComputedStyle as they are: the canvas turns them into rgb.
    canvas.clearRect(0, 0, 1, 1)
    canvas.fillStyle = '#000'
    canvas.fillStyle = colour
    canvas.fillRect(0, 0, 1, 1)
    const [r, g, b, a] = canvas.getImageData(0, 0, 1, 1).data

    return [r!, g!, b!, a! / 255]
  }

  const over = (top: [number, number, number, number], bottom: [number, number, number]): [number, number, number] =>
    [0, 1, 2].map(i => top[i]! * top[3] + bottom[i]! * (1 - top[3])) as [number, number, number]

  const luminance = ([r, g, b]: [number, number, number]): number => {
    const channel = (value: number) => {
      const c = value / 255

      return c <= 0.03928 ? c / 12.92 : ((c + 0.055) / 1.055) ** 2.4
    }

    return 0.2126 * channel(r) + 0.7152 * channel(g) + 0.0722 * channel(b)
  }

  const contrast = (a: [number, number, number], b: [number, number, number]): number => {
    const [high, low] = [luminance(a), luminance(b)].sort((x, y) => y - x)

    return Math.round(((high! + 0.05) / (low! + 0.05)) * 100) / 100
  }

  /** The colour behind an element: its own background and those of its ancestors, laid over each other. */
  const backgroundBehind = (element: Element | null): [number, number, number] => {
    const layers: [number, number, number, number][] = []

    for (let current = element; current; current = parentOf(current)) {
      const colour = rgba(getComputedStyle(current).backgroundColor)

      if (colour[3] > 0) {
        layers.push(colour)

        if (colour[3] >= 1) {
          break
        }
      }
    }

    let result: [number, number, number] = [255, 255, 255]

    for (const layer of layers.reverse()) {
      result = over(layer, result)
    }

    return result
  }

  const px = (value: string): number => Number.parseFloat(value) || 0

  /** The ring of the focused element: on itself or on one of the next wrappers (up to four levels, across shadow roots). */
  type Ring = { on: string, kind: 'outline' | 'box-shadow' | 'none', width: number, contrast: number, box: { x: number, y: number, width: number, height: number }, offset: number, inset: boolean }
  const boxOf = (element: Element) => {
    const box = element.getBoundingClientRect()

    return { x: box.x, y: box.y, width: box.width, height: box.height }
  }
  const ringOf = (element: Element): Ring => {
    let current: Element | null = element

    for (let level = 0; current && level < 5; level++, current = parentOf(current)) {
      const style = getComputedStyle(current)

      if (style.outlineStyle !== 'none' && px(style.outlineWidth) > 0) {
        const colour = rgba(style.outlineColor)
        // The outline lies outside the box (offset >= 0): what is behind it is the background of the parent.
        const behind = px(style.outlineOffset) >= 0 ? backgroundBehind(parentOf(current)) : backgroundBehind(current)

        return { on: describe(current), kind: 'outline', width: px(style.outlineWidth), contrast: contrast(over(colour, behind), behind), box: boxOf(current), offset: px(style.outlineOffset), inset: false }
      }

      if (style.boxShadow && style.boxShadow !== 'none') {
        // "rgb(…) 0px 0px 0px 3px[, …]": a ring has a spread, a soft shadow of a card has none.
        let best: { width: number, colour: string } | null = null

        for (const shadow of style.boxShadow.split(/,(?![^(]*\))/)) {
          const colour = /(rgba?|oklch|oklab|lab|lch|color)\([^)]*\)|#[0-9a-f]{3,8}/i.exec(shadow)?.[0] ?? style.color
          const lengths = shadow.replace(colour, '').trim().split(/\s+/).filter(part => /px$/.test(part)).map(px)
          const spread = lengths[3] ?? 0

          if (spread >= 1 && (!best || spread > best.width)) {
            best = { width: spread, colour }
          }
        }

        if (best) {
          const behind = /inset/.test(style.boxShadow) ? backgroundBehind(current) : backgroundBehind(parentOf(current))

          return { on: describe(current), kind: 'box-shadow', width: best.width, contrast: contrast(over(rgba(best.colour), behind), behind), box: boxOf(current), offset: 0, inset: /inset/.test(style.boxShadow) }
        }
      }
    }

    return { on: describe(element), kind: 'none', width: 0, contrast: 0, box: boxOf(element), offset: 0, inset: false }
  }

  // ─── Visible, covered ────────────────────────────────────────

  const shown = (element: Element): boolean => {
    const box = element.getBoundingClientRect()

    if (box.width < 1 || box.height < 1) {
      return false
    }

    for (let current: Element | null = element; current; current = parentOf(current)) {
      const style = getComputedStyle(current)

      if (style.visibility === 'hidden' || style.display === 'none' || Number(style.opacity) === 0) {
        return false
      }
    }

    // Moved off the page on purpose ("visually hidden" outside the viewport, clip to one pixel).
    return box.right > 0 && box.bottom > -10000 && !(box.width <= 1 && box.height <= 1)
  }

  const fixedBar = (element: Element): Element | null => {
    for (let current: Element | null = element; current; current = parentOf(current)) {
      const position = getComputedStyle(current).position

      if (position === 'fixed' || position === 'sticky') {
        return current
      }
    }

    return null
  }

  const contains = (outer: Element, inner: Element): boolean => {
    for (let current: Element | null = inner; current; current = parentOf(current)) {
      if (current === outer) {
        return true
      }
    }

    return false
  }

  /** Whether fixed or sticky bars cover the element completely (five points: the corners and the middle). */
  const obscured = (element: Element): boolean => {
    const box = element.getBoundingClientRect()
    const points = [[box.left + 2, box.top + 2], [box.right - 2, box.top + 2], [box.left + 2, box.bottom - 2], [box.right - 2, box.bottom - 2], [box.left + box.width / 2, box.top + box.height / 2]]

    return points.every(([x, y]) => {
      if (x! < 0 || y! < 0 || x! > innerWidth || y! > innerHeight) {
        return true
      }

      let hit = document.elementFromPoint(x!, y!)

      while (hit?.shadowRoot) {
        const inner = hit.shadowRoot.elementFromPoint(x!, y!)

        if (!inner || inner === hit) {
          break
        }

        hit = inner
      }

      if (!hit || contains(element, hit) || contains(hit, element)) {
        return false
      }

      const bar = fixedBar(hit)

      return bar !== null && !contains(bar, element)
    })
  }

  if (mode === 'stop') {
    // Web Awesome fades the ring in (a transition of the colour): measure the end, not a step in between. The list of
    // the document includes the animations in shadow roots.
    for (const animation of document.getAnimations()) {
      try {
        animation.finish()
      } catch {
        // An endless animation (a spinner) cannot finish: it is no ring.
      }
    }

    const element = deepActive()

    if (!element) {
      return null
    }

    const box = element.getBoundingClientRect();
    // Kept for the measure of the ring: blur, picture, focus again (ringByDifference).
    (window as unknown as { __focusedStop: Element }).__focusedStop = element
    const hostBox = lightHost(element).getBoundingClientRect()

    return {
      hostBox: { x: hostBox.x, y: hostBox.y, width: hostBox.width, height: hostBox.height },
      selfShown: shown(element),
      key: keyOf(element),
      role: roleOf(element),
      name: nameOf(element),
      host: describe(lightHost(element)),
      top: Math.round(box.top + scrollY),
      left: Math.round(box.left + scrollX),
      width: Math.round(box.width),
      height: Math.round(box.height),
      // The native input of a switch or checkbox is hidden on purpose, the control around it shows the focus: visible
      // is what the light host shows.
      invisible: !shown(element) && !shown(lightHost(element)),
      obscured: shown(element) && obscured(element),
      ring: ringOf(element)
    }
  }

  // ─── Everywhere in the page (light DOM and every shadow root) ─

  const all = (): Element[] => {
    const found: Element[] = []
    const walk = (root: Document | ShadowRoot) => {
      for (const element of Array.from(root.querySelectorAll('*'))) {
        found.push(element)

        if (element.shadowRoot) {
          walk(element.shadowRoot)
        }
      }
    }
    walk(document)

    return found
  }

  if (mode === 'positive-tabindex') {
    return all().filter(element => Number(element.getAttribute('tabindex')) > 0).map(element => `${describe(lightHost(element))} › ${describe(element)} tabindex=${element.getAttribute('tabindex')}`)
  }

  // mode === 'candidates': what the mouse can reach in the light DOM. A control (link, button, field, Web Awesome
  // control) or anything that shows the hand pointer. Only the outermost of nested ones counts, disabled ones not.
  const controls = 'a[href], button, input:not([type=hidden]), select, textarea, summary, [contenteditable=""], [contenteditable=true], [tabindex]:not([tabindex="-1"]), wa-button, wa-input, wa-textarea, wa-select, wa-checkbox, wa-switch, wa-radio, wa-tab, wa-color-picker, wa-slider, wa-copy-button, wa-details'
  const disabled = (element: Element): boolean => element.hasAttribute('disabled') || element.getAttribute('aria-disabled') === 'true' || element.closest('[inert], [disabled]') !== null
  const pointer = (element: Element): boolean => getComputedStyle(element).cursor === 'pointer'
  const result: { light: string, name: string, top: number, left: number }[] = []
  const counted: Element[] = []

  for (const element of Array.from(document.body.querySelectorAll('*'))) {
    if (element.closest('#nuxt-devtools-container, nuxt-devtools-frame, [data-v-inspector], .nuxt-devtools')) {
      continue
    }

    if (!(element.matches(controls) || pointer(element)) || disabled(element) || !shown(element)) {
      continue
    }

    // Inside a control that is already counted (the text of a link, the icon of a button, a hand inherited from a row).
    if (counted.some(outer => outer.contains(element))) {
      continue
    }

    // A label or a tag inside a control of Web Awesome: the control counts.
    if (element.closest('wa-select, wa-input, wa-textarea, wa-checkbox, wa-switch, wa-radio, wa-button, wa-tab, wa-details') !== element && element.closest('wa-select, wa-input, wa-textarea, wa-checkbox, wa-switch, wa-radio, wa-button, wa-tab, wa-details')) {
      continue
    }

    counted.push(element)
    const box = element.getBoundingClientRect()
    result.push({ light: keyOf(element), name: nameOf(element) || describe(element), top: Math.round(box.top + scrollY), left: Math.round(box.left + scrollX) })
  }

  return result
}

export interface Candidate {
  light: string
  name: string
  top: number
  left: number
}

type RawStop = Omit<TabStop, 'light' | 'dark'> & { ring: MeasuredRing, hostBox: { x: number, y: number, width: number, height: number }, selfShown: boolean }

async function currentStop(page: Page): Promise<RawStop | null> {
  return await page.evaluate(inPage, 'stop') as RawStop | null
}

/**
 * The ring as the eye sees it, measured like WCAG 2.4.13 describes it: a picture of the control with the focus and one
 * without (blurred for the moment, then focused again), compared pixel by pixel. The indicator is every pixel that
 * changes with a contrast of at least 3:1; its area divided by the perimeter of the control is its thickness in
 * pixels. So it does not matter which element of the shadow root draws the ring (an ancestor, a sibling like the track
 * of a switch, or a part inside the host like a tab). A ring that is cut off by a scrolling box counts only as far as
 * it shows.
 */
async function ringByDifference(page: Page, focusedStop: RawStop): Promise<FocusRing> {
  // Tab scrolls a control just into the window: its ring may still lie below the edge. Into the middle, then measure.
  await page.evaluate(() => ((window as unknown as { __focusedStop?: HTMLElement }).__focusedStop)?.scrollIntoView({ block: 'center', inline: 'nearest' }))
  const stop = await currentStop(page) ?? focusedStop
  const base = { on: stop.ring.on, kind: stop.ring.kind, styleContrast: stop.ring.contrast }
  const pad = 14
  const viewport = page.viewportSize() ?? { width: 1280, height: 720 }
  // Around the part that draws the ring by its styles (the frame of a field, not its label above; not a tooltip below);
  // around the whole control when no style shows a ring (the picture decides then).
  // The hidden input of a switch has an outline of its own that nobody sees: then the whole control.
  const area = stop.ring.kind !== 'none' && stop.ring.box.width > 0 && stop.selfShown ? stop.ring.box : stop.hostBox
  const x = Math.max(0, Math.floor(area.x - pad))
  const y = Math.max(0, Math.floor(area.y - pad))
  const width = Math.min(viewport.width, Math.ceil(area.x + area.width + pad)) - x
  const height = Math.min(viewport.height, Math.ceil(area.y + area.height + pad)) - y

  if (width < 2 || height < 2) {
    return { ...base, width: 0, contrast: 0, sides: [0, 0, 0, 0] }
  }

  const clip = { x, y, width, height }
  const shot = async () => (await page.screenshot({ clip, animations: 'disabled', caret: 'hide' })).toString('base64')
  const settle = () => page.evaluate(() => {
    for (const animation of document.getAnimations()) {
      try {
        animation.finish()
      } catch {
        // endless (a spinner)
      }
    }
  })

  await settle()
  const withFocus = await shot()
  await page.evaluate(() => (document.activeElement as HTMLElement | null)?.blur())
  await settle()
  const withoutFocus = await shot()
  // Back to where Tab left it: after a keyboard move, Chromium shows :focus-visible for a focus by script too.
  await page.evaluate(() => ((window as unknown as { __focusedStop?: HTMLElement }).__focusedStop)?.focus())
  await settle()

  if (process.env.KEYBOARD_DEBUG_DIR) {
    const { writeFileSync, mkdirSync } = await import('node:fs')
    const name = `${stop.role}-${stop.name}`.replace(/[^\p{L}\p{N}-]+/gu, '_').slice(0, 50)
    mkdirSync(process.env.KEYBOARD_DEBUG_DIR, { recursive: true })
    writeFileSync(`${process.env.KEYBOARD_DEBUG_DIR}/${name}-a.png`, Buffer.from(withFocus, 'base64'))
    writeFileSync(`${process.env.KEYBOARD_DEBUG_DIR}/${name}-b.png`, Buffer.from(withoutFocus, 'base64'))
  }

  const changed = await page.evaluate(async ([a, b]) => {
    const pixels = async (data: string) => {
      const image = new Image()
      image.src = `data:image/png;base64,${data}`
      await image.decode()
      const canvas = document.createElement('canvas')
      canvas.width = image.width
      canvas.height = image.height
      const context = canvas.getContext('2d')!
      context.drawImage(image, 0, 0)

      return { data: context.getImageData(0, 0, image.width, image.height).data, width: image.width, height: image.height }
    }
    const channel = (value: number) => {
      const c = value / 255

      return c <= 0.03928 ? c / 12.92 : ((c + 0.055) / 1.055) ** 2.4
    }
    const luminance = (d: Uint8ClampedArray, i: number) => 0.2126 * channel(d[i]!) + 0.7152 * channel(d[i + 1]!) + 0.0722 * channel(d[i + 2]!)
    const first = await pixels(a!)
    const second = await pixels(b!)
    const { width, height } = first
    const mask = new Uint8Array(width * height)
    let count = 0
    let strongest = 1
    let [left, top, right, bottom] = [width, height, -1, -1]

    for (let p = 0; p < width * height; p++) {
      const i = p * 4
      const [high, low] = [luminance(first.data, i), luminance(second.data, i)].sort((m, n) => n - m)
      const ratio = (high! + 0.05) / (low! + 0.05)

      strongest = Math.max(strongest, ratio)

      if (ratio >= 3) {
        mask[p] = 1
        count++
        const [px, py] = [p % width, Math.floor(p / width)]
        left = Math.min(left, px)
        right = Math.max(right, px)
        top = Math.min(top, py)
        bottom = Math.max(bottom, py)
      }
    }

    if (count === 0) {
      return { count, strongest: Math.round(strongest * 100) / 100, thickness: 0, sides: [0, 0, 0, 0] }
    }

    // The thickness on each side (top, right, bottom, left), against the surroundings (WCAG: 3:1 to what is next to it).
    // On the middle line of a side, from the edge of the picture inwards: the surface is the pixel at the edge; the ring
    // starts at the first pixel that changed with the focus and stands out from the surface by 3:1, and is as thick
    // as the pixels in a row that stand out so. A ring that colours a grey frame that was there before counts with its
    // full width; a side that is cut off (a scrolling box) has no such pixel and counts 0.
    const ratio = (d1: Uint8ClampedArray, i1: number, d2: Uint8ClampedArray, i2: number) => {
      const [high, low] = [luminance(d1, i1), luminance(d2, i2)].sort((m, n) => n - m)

      return (high! + 0.05) / (low! + 0.05)
    }
    const side = (x: number, y: number, dx: number, dy: number) => {
      const index = (px: number, py: number) => (py * width + px) * 4
      const inside = (px: number, py: number) => px >= 0 && py >= 0 && px < width && py < height
      const surface = index(x, y)
      let n = 0

      for (let step = 0; step < 22 && inside(x, y); step++, x += dx, y += dy) {
        const i = index(x, y)

        if (ratio(first.data, i, first.data, surface) >= 3 && ratio(first.data, i, second.data, i) >= 1.2) {
          while (inside(x, y) && ratio(first.data, index(x, y), first.data, surface) >= 3) {
            n++
            x += dx
            y += dy
          }

          return n
        }
      }

      return 0
    }
    // The same middle lines, counting only pixels that changed by 3:1 (a ring on a plain surface; the picture may end at
    // the edge of the window, where no surface is left to compare with).
    const at = (px: number, py: number) => px >= 0 && py >= 0 && px < width && py < height && mask[py * width + px] === 1
    const changedRun = (x: number, y: number, dx: number, dy: number) => {
      let n = 0

      for (let step = 0; step < 22 && !at(x, y); step++) {
        x += dx
        y += dy
      }

      while (at(x, y)) {
        n++
        x += dx
        y += dy
      }

      return n
    }
    // Either way of seeing it counts: the ring stands out from the surface, or its pixels changed strongly.
    const both = (x: number, y: number, dx: number, dy: number) => Math.max(side(x, y, dx, dy), changedRun(x, y, dx, dy))
    const [midX, midY] = [Math.round(width / 2), Math.round(height / 2)]
    const sides = [both(midX, 0, 0, 1), both(width - 1, midY, -1, 0), both(midX, height - 1, 0, -1), both(0, midY, 1, 0)]

    return { count, strongest: Math.round(strongest * 100) / 100, thickness: Math.min(...sides), sides }
  }, [withFocus, withoutFocus])

  return { ...base, width: changed.thickness, contrast: changed.strongest, sides: changed.sides as [number, number, number, number] }
}

/** Light or dark without reloading: the same classes the app sets on <html> (plugins/webawesome.client.ts). */
export async function setScheme(page: Page, scheme: 'light' | 'dark'): Promise<void> {
  await page.evaluate((dark) => {
    document.documentElement.classList.toggle('wa-dark', dark)
    document.documentElement.classList.toggle('wa-light', !dark)

    // The colours fade to the other scheme: measure the end, not a step in between.
    for (const animation of document.getAnimations()) {
      try {
        animation.finish()
      } catch {
        // endless (a spinner)
      }
    }
  }, scheme === 'dark')

  // A transition inside a shadow root can start a frame later (once seen in wa-select, dark): finish those too.
  await page.evaluate(() => new Promise<void>(resolve => requestAnimationFrame(() => requestAnimationFrame(() => {
    for (const animation of document.getAnimations({ subtree: true } as GetAnimationsOptions)) {
      try {
        animation.finish()
      } catch {
        // endless (a spinner)
      }
    }

    resolve()
  }))))
}

export interface TabWalk {
  stops: TabStop[]
  /** Tab went round without coming back to the start (the focus stayed in one place or circled in a part). */
  trapped: boolean
  /** Stopped at the limit of stops (a very long page). */
  truncated: boolean
  /** The stops Shift+Tab reaches from the end, as keys, in the order of Tab (for the comparison). */
  backward: string[]
}

/** Starts the walk from the top of the document: call it right after the page was loaded, before anything got the focus. */
async function fromTop(page: Page): Promise<void> {
  await page.evaluate(() => {
    window.scrollTo(0, 0)

    // The sign-in pages put the focus into their first field: Tab has to start at the top of the page all the same.
    if (document.activeElement && document.activeElement !== document.body) {
      document.body.tabIndex = -1
      document.body.focus()
      document.body.removeAttribute('tabindex')
    }
  })
}

/**
 * Tab through the page from the top until the focus leaves the page (or comes back to the first stop), measuring the
 * ring of every stop in light and dark. Then Shift+Tab back from the last stop.
 */
export async function walkTabs(page: Page, { limit = 160, schemes = ['light', 'dark'] as ('light' | 'dark')[], rings }: { limit?: number, schemes?: ('light' | 'dark')[], rings?: Map<string, Pick<TabStop, 'light' | 'dark'>> } = {}): Promise<TabWalk> {
  await fromTop(page)
  const stops: TabStop[] = []
  const seen = new Set<string>()
  let trapped = false
  let truncated = false
  let emptyInARow = 0

  for (let step = 0; step < limit; step++) {
    await page.keyboard.press('Tab')
    const stop = await currentStop(page)

    if (!stop) {
      // The focus left the page (to the browser) or sits on the body: the round is over.
      emptyInARow++

      if (stops.length > 0 || emptyInARow > 2) {
        break
      }

      continue
    }

    if (seen.has(stop.key)) {
      // Back at the start: a round. Anywhere else: the focus goes round in a part of the page.
      trapped = stop.key !== stops[0]?.key
      break
    }

    seen.add(stop.key)
    const { ring: _ring, hostBox: _box, selfShown: _shown, ...rest } = stop
    const measured: TabStop = { ...rest }

    // The same control looks the same everywhere: its ring is measured once per run (rings, kept by the caller). The same
    // is the bars around the page (same place in the document), or in the content the same kind of control with the
    // same size, drawn by the same part.
    const inContent = stop.key.includes('/main:')
    const signature = inContent ? `${stop.host}|${stop.role}|${stop.width}x${stop.height}|${stop.ring.on}` : stop.key
    const known = rings?.get(signature)

    if (known) {
      measured.cached = true
      Object.assign(measured, known)
    } else {
      for (const scheme of schemes) {
        await setScheme(page, scheme)
        const now = await currentStop(page)
        measured[scheme] = await ringByDifference(page, now ?? stop)
      }

      await setScheme(page, 'light')
      rings?.set(signature, { light: measured.light, dark: measured.dark })
    }

    stops.push(measured)

    if (step === limit - 1) {
      truncated = true
    }
  }

  // Backwards: from the last stop, Shift+Tab as many times as there were stops.
  const backward: string[] = []

  if (stops.length > 1 && !trapped && !truncated) {
    for (let step = 0; step < stops.length + 2; step++) {
      await page.keyboard.press('Shift+Tab')
      const stop = await currentStop(page)

      if (!stop) {
        if (backward.length > 0) {
          break
        }

        continue
      }

      if (backward.includes(stop.key)) {
        break
      }

      backward.push(stop.key)
    }
  }

  return { stops, trapped, truncated, backward: backward.reverse() }
}

/** What the mouse can reach in the light DOM (see inPage, mode "candidates"). */
export async function mouseTargets(page: Page): Promise<Candidate[]> {
  return await page.evaluate(inPage, 'candidates') as Candidate[]
}

/** Elements with tabindex > 0, anywhere (also in shadow roots). */
export async function positiveTabindex(page: Page): Promise<string[]> {
  return await page.evaluate(inPage, 'positive-tabindex') as string[]
}

/**
 * The mouse targets that no tab stop reaches. A target counts as reached when a stop lies inside it or it lies inside
 * the light host of a stop (keys are paths, so "inside" is a prefix).
 */
export function unreachable(targets: Candidate[], walk: TabWalk): Candidate[] {
  const lightKeys = walk.stops.map(stop => stop.key.split('/#shadow')[0]!)
  const reached = (path: string) => lightKeys.some(key => key === path || key.startsWith(`${path}/`) || path.startsWith(`${key}/`))

  return targets.filter((target) => {
    if (reached(target.light)) {
      return false
    }

    // Tabs, radios and menu items: one stop for the group, the arrow keys move within (roving tabindex, WAI-ARIA).
    const group = /^(.*)\/(wa-tab|wa-radio|wa-dropdown-item):\d+$/.exec(target.light)

    return !(group && lightKeys.some(key => key.startsWith(`${group[1]}/${group[2]}:`)))
  })
}

/** The deep focused element now, as a stop (for the dialogs: where the focus is). */
export async function focused(page: Page): Promise<RawStop | null> {
  return await currentStop(page)
}

/** A short line per stop for the report: "role · name". */
export function orderLines(walk: TabWalk): string[] {
  return walk.stops.map((stop, index) => `${index + 1}. ${stop.role} · ${stop.name || '(ohne Namen)'}${stop.invisible ? ' · UNSICHTBAR' : ''}`)
}

/** Whether the deep focused element lies inside the first element that matches the selector (across shadow roots). */
export async function focusInside(page: Page, selector: string): Promise<boolean> {
  return await page.evaluate((css) => {
    const container = document.querySelector(css)
    let element: Element | null = document.activeElement

    while (element?.shadowRoot?.activeElement) {
      element = element.shadowRoot.activeElement
    }

    for (let current = element; current;) {
      if (current === container) {
        return true
      }

      const root = current.getRootNode()
      current = current.parentElement ?? (root instanceof ShadowRoot ? root.host : null)
    }

    return false
  }, selector)
}
