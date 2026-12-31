// Where the icons of the build come from: ALWAYS Font Awesome Free (public npm package, style "solid"; Auftrag 160). The
// repository is public and a build may go to others, so no licensed file gets into it.
//
// Font Awesome Pro "Duotone Light" is added at runtime: the operator puts the files next to the build on the server
// (`npm run icons:fetch -- --target <folder>`, served as /icons-pro/<version>/) and an admin switches to them in the
// settings (app/composables/useIconSet.ts). Only the version and the style are known here, from pro-assets.json.
import { existsSync, mkdirSync, readdirSync, readFileSync, writeFileSync } from 'node:fs'
import { join } from 'node:path'

/** Style folder of the Pro icons, the only one the private repository holds at this tag. */
export const PRO_STYLE = 'duotone-light'

/** Search catalogue of the icon picker: [name, label, search terms] per icon. */
export function buildCatalog(names, metadata) {
  return names.map((name) => {
    const entry = metadata[name]

    return [name, entry?.label ?? name, (entry?.search?.terms ?? []).join(' ')]
  })
}

/**
 * The Pro icons of this version: what the app looks for on the server, and the folder `npm run icons:fetch` writes on a
 * computer of a developer. The development server serves that folder (nuxt.config.ts, $development), a build never.
 *
 * @param {string} root the folder frontend/
 * @returns {{ version: string, style: string, assets: { dir: string, baseURL: string }[] }}
 */
export function proIcons(root) {
  const { version } = JSON.parse(readFileSync(join(root, 'pro-assets.json'), 'utf8'))
  const dir = join(root, 'vendor/fontawesome', version)

  return {
    version,
    style: PRO_STYLE,
    assets: existsSync(join(dir, 'catalog.json')) ? [{ dir, baseURL: `/icons-pro/${version}` }] : []
  }
}

/**
 * @param {string} root the folder frontend/
 * @returns {{ version: string, style: string, assets: { dir: string, baseURL: string }[] }}
 */
export function resolveIconSource(root) {
  const packageDir = join(root, 'node_modules/@fortawesome/fontawesome-free')

  if (!existsSync(packageDir)) {
    throw new Error('@fortawesome/fontawesome-free is not installed (npm ci).')
  }

  const version = `${JSON.parse(readFileSync(join(packageDir, 'package.json'), 'utf8')).version}-free`
  const svgDir = join(packageDir, 'svgs-full/solid')
  const catalogDir = join(root, 'node_modules/.cache/icon-catalog', version)
  const catalogFile = join(catalogDir, 'catalog.json')

  if (!existsSync(catalogFile)) {
    const metadata = JSON.parse(readFileSync(join(packageDir, 'metadata/icon-families.json'), 'utf8'))
    const names = readdirSync(svgDir).filter(file => file.endsWith('.svg')).map(file => file.slice(0, -4)).sort()
    mkdirSync(catalogDir, { recursive: true })
    writeFileSync(catalogFile, JSON.stringify({ version, icons: buildCatalog(names, metadata) }))
  }

  return {
    version,
    style: 'solid',
    assets: [
      { dir: svgDir, baseURL: `/icons/${version}/solid` },
      { dir: catalogDir, baseURL: `/icons/${version}` }
    ]
  }
}
