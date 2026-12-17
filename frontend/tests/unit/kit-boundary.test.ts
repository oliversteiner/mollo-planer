import { existsSync, readdirSync, readFileSync, statSync } from 'node:fs'
import { dirname, join, normalize, relative } from 'node:path'
import { fileURLToPath } from 'node:url'
import { describe, expect, it } from 'vitest'

/**
 * The border between the kit and the planner in the frontend (Auftrag 123, docs/kit-landkarte.md): files of the kit
 * layer import nothing of the app, neither through `~/` or `@/` (in a layer they point at the app) nor through a
 * relative path out of the layer. The layer comes with K4; until then the check is skipped.
 */
const layer = join(dirname(fileURLToPath(import.meta.url)), '../../layers/core')

function filesIn(dir: string): string[] {
  return readdirSync(dir).flatMap((name) => {
    const path = join(dir, name)
    if (statSync(path).isDirectory()) {
      return name === 'node_modules' ? [] : filesIn(path)
    }

    return /\.(vue|ts|js|mjs)$/.test(name) ? [path] : []
  })
}

/** The imports of a file that reach into the app, as "file: import". */
function importsOfTheApp(root: string, file: string, source: string): string[] {
  const found: string[] = []
  for (const match of source.matchAll(/(?:from\s+|import\s*\(\s*|import\s+)['"]([^'"]+)['"]/g)) {
    const target = match[1]!
    const leavesLayer = target.startsWith('.') && relative(root, normalize(join(dirname(file), target))).startsWith('..')
    if (target.startsWith('~/') || target.startsWith('@/') || leavesLayer) {
      found.push(`${relative(root, file)}: ${target}`)
    }
  }

  return found
}

describe('kit border in the frontend', () => {
  it('finds imports into the app and lets imports inside the layer pass', () => {
    const root = '/x/layers/core'
    const source = `import a from '~/components/project/Timeline.vue'\nimport b from './utils/names'\nimport c from '../../app/pages/index.vue'\nconst d = await import('@/utils/planer')`

    expect(importsOfTheApp(root, `${root}/components/Shell.vue`, source)).toEqual([
      'components/Shell.vue: ~/components/project/Timeline.vue',
      'components/Shell.vue: ../../app/pages/index.vue',
      'components/Shell.vue: @/utils/planer'
    ])
  })

  it.skipIf(!existsSync(layer))('layers/core imports nothing of the app (applies from K4)', () => {
    const found = filesIn(layer).flatMap(file => importsOfTheApp(layer, file, readFileSync(file, 'utf8')))

    expect(found).toEqual([])
  })
})
