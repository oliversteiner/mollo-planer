#!/usr/bin/env node
// Fetches the Font Awesome Pro icons (about 10 MB) from the private repository. A tool of the operator: the build never
// uses them (Auftrag 160). This repository is public, so they are never committed.
//
//   npm run icons:fetch -- --target <folder>   writes <folder>/<version>/, the folder is served as /icons-pro/
//   npm run icons:fetch                        writes frontend/vendor/fontawesome/<version>/ (ignored by git), which only
//                                              the development server shows
//
// Which repository, tag, commit and version: frontend/pro-assets.json. A tag can be moved, a commit cannot: HEAD of the
// clone must be exactly that commit, and the catalogue must name the version, otherwise nothing is written.
// Locally the login of git/gh is used. In CI the environment variable PRO_ASSETS_TOKEN (read-only token for the one
// repository) is sent as a header and is not stored in the clone. PRO_ASSETS_URL replaces the address (for tests).
import { spawnSync } from 'node:child_process'
import { cpSync, existsSync, mkdirSync, mkdtempSync, readFileSync, renameSync, rmSync } from 'node:fs'
import { tmpdir } from 'node:os'
import { dirname, join, resolve } from 'node:path'
import { fileURLToPath } from 'node:url'
import { parseArgs } from 'node:util'

const root = join(dirname(fileURLToPath(import.meta.url)), '..')
const config = JSON.parse(readFileSync(join(root, 'pro-assets.json'), 'utf8'))
const { values: options } = parseArgs({ options: { target: { type: 'string' } } })

if (options.target === '') {
  console.error('--target needs a folder.')
  process.exit(1)
}

// The build copies everything in public/ and .output/ goes out as it is: licensed files must not get there.
const parent = options.target ? resolve(process.env.INIT_CWD ?? process.cwd(), options.target) : join(root, 'vendor/fontawesome')

for (const folder of ['public', '.output', 'dist']) {
  if (`${parent}/`.startsWith(`${join(root, folder)}/`)) {
    console.error(`${parent} is part of the build. Font Awesome Pro is licensed and never goes into a build.`)
    process.exit(1)
  }
}

const target = join(parent, config.version)

if (existsSync(join(target, 'duotone-light')) && existsSync(join(target, 'catalog.json'))) {
  console.log(`Font Awesome Pro ${config.version} is already in ${target}.`)
  process.exit(0)
}

const url = process.env.PRO_ASSETS_URL || `https://github.com/${config.repository}.git`
const token = process.env.PRO_ASSETS_TOKEN
const authentication = token
  ? ['-c', `http.extraheader=Authorization: Basic ${Buffer.from(`x-access-token:${token}`).toString('base64')}`]
  : []
const work = mkdtempSync(join(tmpdir(), 'pro-assets-'))
const clone = spawnSync('git', [...authentication, 'clone', '--quiet', '--depth', '1', '--branch', config.ref, url, work], {
  stdio: ['ignore', 'inherit', 'inherit'],
  env: { ...process.env, GIT_TERMINAL_PROMPT: '0' }
})

if (clone.status !== 0) {
  rmSync(work, { recursive: true, force: true })
  console.error(`Could not get ${config.repository} (${config.ref}). No access? The app works without them (Font Awesome Free).`)
  process.exit(1)
}

const head = spawnSync('git', ['-C', work, 'rev-parse', 'HEAD'], { encoding: 'utf8' }).stdout.trim()

if (head !== config.commit) {
  rmSync(work, { recursive: true, force: true })
  console.error(`${config.repository} at ${config.ref} is commit ${head}, expected ${config.commit} (pro-assets.json). Nothing was written.`)
  process.exit(1)
}

const source = join(work, 'fontawesome', config.version)

if (!existsSync(join(source, 'duotone-light'))) {
  rmSync(work, { recursive: true, force: true })
  console.error(`fontawesome/${config.version}/duotone-light is missing in ${config.repository} at ${config.ref}.`)
  process.exit(1)
}

const catalog = existsSync(join(source, 'catalog.json')) ? JSON.parse(readFileSync(join(source, 'catalog.json'), 'utf8')) : null

if (catalog?.version !== config.version) {
  rmSync(work, { recursive: true, force: true })
  console.error(`fontawesome/${config.version}/catalog.json is missing or names another version (${catalog?.version}). Nothing was written.`)
  process.exit(1)
}

// First beside the target, then renamed: a copy that was interrupted must not look like a complete folder.
const partial = `${target}.partial`
rmSync(partial, { recursive: true, force: true })
mkdirSync(parent, { recursive: true })
cpSync(source, partial, { recursive: true })
rmSync(target, { recursive: true, force: true })
renameSync(partial, target)
rmSync(work, { recursive: true, force: true })
console.log(`Font Awesome Pro ${config.version} written to ${target}.`)
