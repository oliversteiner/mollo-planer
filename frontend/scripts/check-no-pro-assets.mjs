#!/usr/bin/env node
// Guard (task 38, 42 C): this repository is public, Font Awesome Pro files and the skills of Web Awesome Pro are licensed.
// Fails when a tracked file is a Pro icon (the header "Font Awesome Pro" is in the comment of every Pro SVG), lies in
// frontend/vendor/ (Font Awesome icons and the Web Awesome Pro tarball, Auftrag 93), lies in a .claude/skills/webawesome* folder (copied from the package webawesome-pro), or is a file
// under .claude/skills/ whose head names "Web Awesome Pro".
//
// With `--build` it checks the built files in .output/public instead (Auftrag 160): a build holds Font Awesome Free only.
import { execFileSync } from 'node:child_process'
import { existsSync, readdirSync, readFileSync } from 'node:fs'
import { basename, dirname, join, relative } from 'node:path'
import { fileURLToPath } from 'node:url'

const marker = /Font Awesome Pro/i
const skillMarker = /Web Awesome Pro|webawesome-pro/i
const webAwesomeSkills = /(^|\/)\.claude\/skills\/webawesome[^/]*\//

/**
 * @param {string} repoRoot the folder of the repository
 * @returns {string[]} tracked paths that must not be in the repository
 */
export function findProAssets(repoRoot) {
  const files = execFileSync('git', ['ls-files', '-z'], { cwd: repoRoot, maxBuffer: 64 * 1024 * 1024 })
    .toString('utf8')
    .split('\0')
    .filter(Boolean)

  return files.filter((file) => {
    if (file.startsWith('frontend/vendor/')) {
      return true
    }

    if (webAwesomeSkills.test(file)) {
      return true
    }

    if (file.includes('.claude/skills/')) {
      try {
        return skillMarker.test(readFileSync(join(repoRoot, file), 'utf8').slice(0, 600))
      } catch {
        return false
      }
    }

    if (!file.endsWith('.svg') && !file.endsWith('.css') && !file.endsWith('.json')) {
      return false
    }

    try {
      return marker.test(readFileSync(join(repoRoot, file), 'utf8').slice(0, 400))
    } catch {
      return false
    }
  })
}

/**
 * @param {string} folder the built files (.output/public)
 * @returns {{ checked: number, found: string[] }} the number of icons and catalogues looked at, and the Pro files among them
 */
export function findProInBuild(folder) {
  const found = []
  let checked = 0

  for (const entry of readdirSync(folder, { recursive: true, withFileTypes: true })) {
    if (!entry.isFile()) {
      continue
    }

    const path = join(entry.parentPath, entry.name)
    const name = relative(folder, path)
    const inProFolder = /(^|\/)(icons-pro|duotone-[a-z]+)\//.test(name)

    if (entry.name.endsWith('.svg')) {
      checked++
      if (inProFolder || marker.test(readFileSync(path, 'utf8').slice(0, 400))) {
        found.push(name)
      }
    } else if (basename(name) === 'catalog.json') {
      checked++
      // The catalogue of Free names its version with the suffix "-free".
      if (inProFolder || !/^\{"version":"[^"]+-free"/.test(readFileSync(path, 'utf8').slice(0, 60))) {
        found.push(name)
      }
    } else if (inProFolder) {
      found.push(name)
    }
  }

  return { checked, found }
}

if (process.argv.includes('--build') && process.argv[1] && fileURLToPath(import.meta.url) === process.argv[1]) {
  const folder = join(dirname(fileURLToPath(import.meta.url)), '../.output/public')

  if (!existsSync(folder)) {
    console.error('There is no build in .output/public (npm run build).')
    process.exit(1)
  }

  const { checked, found } = findProInBuild(folder)

  // No icons at all would mean that this check looks in the wrong place.
  if (checked === 0 || found.length > 0) {
    console.error(checked === 0 ? 'The build has no icons.' : `The build holds ${found.length} Font Awesome Pro files:`)
    found.slice(0, 20).forEach(file => console.error(`  ${file}`))
    process.exit(1)
  }

  console.log(`No Pro files in the build (${checked} icons and catalogues checked).`)
} else if (process.argv[1] && fileURLToPath(import.meta.url) === process.argv[1]) {
  const repoRoot = join(dirname(fileURLToPath(import.meta.url)), '../..')
  const found = findProAssets(repoRoot)

  if (found.length > 0) {
    console.error('Licensed Pro files are tracked in this public repository (frontend/vendor/, a file with the header "Font Awesome Pro", or the Web Awesome Pro skills in .claude/skills/):')
    found.slice(0, 20).forEach(file => console.error(`  ${file}`))
    process.exit(1)
  }

  console.log('No Pro files are tracked.')
}
