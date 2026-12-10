#!/usr/bin/env node
// Gets the Web Awesome Pro package (one tarball) from the private repository into frontend/vendor/webawesome/<version>/
// and puts it into the npm cache, so that `npm ci` finds it by the integrity of package-lock.json without the registry
// (the subscription has ended; the perpetual license keeps the last version, 3.14.0). Run it BEFORE `npm ci`:
//
//   npm run webawesome:fetch && npm ci --prefer-offline
//
// The folder is not in git (frontend/vendor/ is ignored): this repository is public. Which repository, tag, version and
// file: frontend/pro-assets.json (entry "webawesome"). Locally the login of git/gh is used. In CI the environment
// variable PRO_ASSETS_TOKEN (read-only token for the one repository) is sent as a header and is not stored in the clone.
// PRO_ASSETS_URL replaces the address (for tests). Without access this stops with an error: never build without it.
import { spawnSync } from 'node:child_process'
import { copyFileSync, existsSync, mkdirSync, mkdtempSync, readFileSync, rmSync } from 'node:fs'
import { tmpdir } from 'node:os'
import { dirname, join } from 'node:path'
import { fileURLToPath } from 'node:url'

const root = join(dirname(fileURLToPath(import.meta.url)), '..')
const config = JSON.parse(readFileSync(join(root, 'pro-assets.json'), 'utf8'))
const wa = config.webawesome
const target = join(root, 'vendor/webawesome', wa.version)
const tarball = join(target, wa.file)

if (!existsSync(tarball)) {
  const url = process.env.PRO_ASSETS_URL || `https://github.com/${config.repository}.git`
  const token = process.env.PRO_ASSETS_TOKEN

  if (process.env.CI && !token && !process.env.PRO_ASSETS_URL) {
    console.error('PRO_ASSETS_TOKEN is not set (a fork or a pull request from a fork has no secrets). Web Awesome Pro is needed to build: stopping.')
    process.exit(1)
  }

  const authentication = token
    ? ['-c', `http.extraheader=Authorization: Basic ${Buffer.from(`x-access-token:${token}`).toString('base64')}`]
    : []
  const work = mkdtempSync(join(tmpdir(), 'pro-assets-'))
  const clone = spawnSync('git', [...authentication, 'clone', '--quiet', '--depth', '1', '--branch', wa.ref, url, work], {
    stdio: ['ignore', 'inherit', 'inherit'],
    env: { ...process.env, GIT_TERMINAL_PROMPT: '0' }
  })

  if (clone.status !== 0) {
    rmSync(work, { recursive: true, force: true })
    console.error(`Could not get ${config.repository} (${wa.ref}). No access (PRO_ASSETS_TOKEN or the login of git/gh)? Web Awesome Pro is needed to build: stopping.`)
    process.exit(1)
  }

  const source = join(work, 'webawesome', wa.version, wa.file)

  if (!existsSync(source)) {
    rmSync(work, { recursive: true, force: true })
    console.error(`webawesome/${wa.version}/${wa.file} is missing in ${config.repository} at ${wa.ref}.`)
    process.exit(1)
  }

  mkdirSync(target, { recursive: true })
  copyFileSync(source, tarball)
  rmSync(work, { recursive: true, force: true })
  console.log(`Web Awesome Pro ${wa.version} written to ${target}.`)
} else {
  console.log(`Web Awesome Pro ${wa.version} is already in ${target}.`)
}

// npm finds the package by its integrity (package-lock.json); the address in the lock file (the old registry) is not asked.
const added = spawnSync('npm', ['cache', 'add', tarball], { stdio: ['ignore', 'inherit', 'inherit'] })

if (added.status !== 0) {
  console.error('npm cache add failed.')
  process.exit(1)
}

console.log('Web Awesome Pro is in the npm cache.')
