import { registerIconLibrary } from '@web.awesome.me/webawesome-pro/dist/webawesome.js'

/**
 * Icon libraries of Web Awesome: both `default` (icons of the app) and
 * `system` (icons inside the components: arrows, check mark, close, ...)
 * load the SVG files from our own server: Font Awesome Free (solid) from
 * /icons/<version>/, which is part of the build, or Font Awesome Pro
 * (Duotone Light) from /icons-pro/<version>/, which the operator puts there.
 * Which one: composables/useIconSet.ts.
 * Nothing comes from the Font Awesome CDN.
 */

/** Names the components ask for in the system library that Font Awesome has under another name. */
const systemAliases: Record<string, string> = {
  'indeterminate': 'minus',
  'play-circle': 'circle-play'
}

/** Same format as the server rule FontAwesomeIconRule. */
export const iconNameFormat = /^[a-z0-9]+(?:-[a-z0-9]+)*$/

/** Folder of the catalogue with the version: `${baseURL}icons/${iconVersion}/` (or icons-pro); the SVGs are in its subfolder <style>. */
export function iconBaseUrl(baseURL: string, iconVersion: string, folder: 'icons' | 'icons-pro' = 'icons'): string {
  return `${baseURL}${folder}/${iconVersion}/`
}

export function iconUrl(iconBase: string, iconStyle: string, name: string): string {
  const file = iconNameFormat.test(name) ? name : 'circle-question'

  return `${iconBase}${iconStyle}/${file}.svg`
}

/**
 * Duotone SVGs have a secondary layer (path with an opacity, 40 %) and a
 * primary layer. Marking them lets the icon colour them apart with
 * --primary-color, --secondary-color, --primary-opacity and
 * --secondary-opacity (and swap-opacity); without these the icon is drawn in
 * the text colour with the 40 % layer, exactly as in the SVG.
 */
export function prepareDuotoneSvg(svg: SVGElement): void {
  if (!svg.hasAttribute('fill')) {
    svg.setAttribute('fill', 'currentColor')
  }

  const paths = [...svg.querySelectorAll('path')]
  const primary = paths.find(path => !path.hasAttribute('opacity'))
  const secondary = paths.find(path => path.hasAttribute('opacity'))

  if (primary && secondary && !svg.hasAttribute('data-duotone-initialized')) {
    primary.setAttribute('data-duotone-primary', '')
    secondary.setAttribute('data-duotone-secondary', '')
    svg.setAttribute('data-duotone-initialized', '')
  }
}

/**
 * @param names other names to ask for, for a set that lacks some icons (utils/icon-free-names.ts)
 */
export function registerAppIcons(iconBase: string, iconStyle: string, names: Readonly<Record<string, string>> = {}): void {
  const url = (name: string) => iconUrl(iconBase, iconStyle, Object.hasOwn(names, name) ? names[name]! : name)

  registerIconLibrary('default', {
    resolver: url,
    mutator: prepareDuotoneSvg
  })

  registerIconLibrary('system', {
    resolver: name => url(systemAliases[name] ?? name),
    mutator: prepareDuotoneSvg
  })
}
