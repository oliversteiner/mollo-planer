import { execFileSync, spawnSync } from 'node:child_process'
import { cpSync, existsSync, mkdirSync, mkdtempSync, readFileSync, writeFileSync } from 'node:fs'
import { tmpdir } from 'node:os'
import { join } from 'node:path'
import { fileURLToPath } from 'node:url'
import { describe, expect, it } from 'vitest'

const script = fileURLToPath(new URL('../../scripts/icons-fetch.mjs', import.meta.url))

function git(cwd: string, ...args: string[]): string {
  return execFileSync('git', ['-c', 'user.name=test', '-c', 'user.email=test@example.invalid', ...args], { cwd, encoding: 'utf8' }).trim()
}

/** A private repository with made-up icons, and a frontend/ folder whose pro-assets.json points to it. */
function setup(options: { catalogVersion?: string, commit?: string } = {}) {
  const work = mkdtempSync(join(tmpdir(), 'fetch-'))
  const assets = join(work, 'assets')
  mkdirSync(join(assets, 'fontawesome/9.9.9/duotone-light'), { recursive: true })
  writeFileSync(join(assets, 'fontawesome/9.9.9/duotone-light/rocket.svg'), '<svg></svg>')
  writeFileSync(join(assets, 'fontawesome/9.9.9/catalog.json'), JSON.stringify({ version: options.catalogVersion ?? '9.9.9', icons: [] }))
  git(assets, 'init', '--quiet')
  git(assets, 'add', '-A')
  git(assets, 'commit', '--quiet', '-m', 'icons')
  git(assets, 'tag', 'icons-9.9.9')

  const frontend = join(work, 'frontend')
  mkdirSync(join(frontend, 'scripts'), { recursive: true })
  cpSync(script, join(frontend, 'scripts/icons-fetch.mjs'))
  writeFileSync(join(frontend, 'pro-assets.json'), JSON.stringify({
    repository: 'example/assets', ref: 'icons-9.9.9', version: '9.9.9', commit: options.commit ?? git(assets, 'rev-parse', 'HEAD')
  }))

  const run = (...args: string[]) => spawnSync('node', ['scripts/icons-fetch.mjs', ...args], {
    cwd: frontend,
    encoding: 'utf8',
    env: { PATH: process.env.PATH, PRO_ASSETS_URL: `file://${assets}` }
  })

  return { work, frontend, run }
}

describe('icons:fetch', () => {
  it('writes the icons of the pinned commit into the target folder, not into the frontend', () => {
    const { work, frontend, run } = setup()
    const target = join(work, 'server/icons-pro')

    expect(run('--target', target).status).toBe(0)
    expect(readFileSync(join(target, '9.9.9/duotone-light/rocket.svg'), 'utf8')).toBe('<svg></svg>')
    expect(existsSync(join(target, '9.9.9.partial'))).toBe(false)
    expect(existsSync(join(frontend, 'vendor'))).toBe(false)
  })

  it('stops when the tag was moved to another commit', () => {
    const { work, run } = setup({ commit: '0'.repeat(40) })
    const result = run('--target', join(work, 'server'))

    expect(result.status).toBe(1)
    expect(result.stderr).toContain('expected 0000')
    expect(existsSync(join(work, 'server'))).toBe(false)
  })

  it('stops when the catalogue names another version', () => {
    const { work, run } = setup({ catalogVersion: '8.0.0' })

    expect(run('--target', join(work, 'server')).status).toBe(1)
    expect(existsSync(join(work, 'server'))).toBe(false)
  })

  it('refuses the folders that become the build', () => {
    const { frontend, run } = setup()

    for (const folder of ['public/icons-pro', '.output/public/icons-pro', 'public']) {
      expect(run('--target', folder).status, folder).toBe(1)
    }
    expect(existsSync(join(frontend, 'public'))).toBe(false)
  })
})
