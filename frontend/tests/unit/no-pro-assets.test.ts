import { execFileSync, spawnSync } from 'node:child_process'
import { copyFileSync, mkdtempSync, mkdirSync, readFileSync, realpathSync, writeFileSync } from 'node:fs'
import { tmpdir } from 'node:os'
import { join } from 'node:path'
import { describe, expect, it } from 'vitest'
// @ts-expect-error plain JavaScript module of the scripts folder
import { findProAssets, findProInBuild } from '../../scripts/check-no-pro-assets.mjs'

function repository(files: Record<string, string>): string {
  const root = mkdtempSync(join(tmpdir(), 'guard-'))
  execFileSync('git', ['init', '--quiet'], { cwd: root })

  for (const [path, content] of Object.entries(files)) {
    mkdirSync(join(root, path, '..'), { recursive: true })
    writeFileSync(join(root, path), content)
  }
  execFileSync('git', ['add', '-A'], { cwd: root })

  return root
}

describe('guard against Font Awesome Pro files in the public repository', () => {
  it('finds a Pro icon by its header and everything in frontend/vendor/', () => {
    const root = repository({
      'frontend/public/rocket.svg': '<svg><!--! Font Awesome Pro 7.3.1 by @fontawesome --></svg>',
      'frontend/vendor/fontawesome/7.3.1/catalog.json': '{}',
      'frontend/public/logo.svg': '<svg></svg>'
    })

    expect(findProAssets(root).sort()).toEqual(['frontend/public/rocket.svg', 'frontend/vendor/fontawesome/7.3.1/catalog.json'])
  })

  it('finds the skills copied from the Web Awesome Pro package, by folder and by header', () => {
    const root = repository({
      'frontend/.claude/skills/webawesome/references/button.md': '# Button',
      'frontend/.claude/skills/webawesome-design/SKILL.md': 'name: webawesome-design',
      'frontend/.claude/skills/other/SKILL.md': '---\nlicense: MIT / Commercial (for Web Awesome Pro)\n---',
      'frontend/.claude/skills/own/SKILL.md': '---\nname: own\n---'
    })

    expect(findProAssets(root).sort()).toEqual([
      'frontend/.claude/skills/other/SKILL.md',
      'frontend/.claude/skills/webawesome-design/SKILL.md',
      'frontend/.claude/skills/webawesome/references/button.md'
    ])
  })

  it('finds nothing in a clean repository', () => {
    expect(findProAssets(repository({ 'frontend/public/logo.svg': '<svg></svg>' }))).toEqual([])
  })

  it('finds nothing in this repository', () => {
    expect(findProAssets(join(__dirname, '../../..'))).toEqual([])
  })
})

describe('guard against Font Awesome Pro files in a build', () => {
  function build(files: Record<string, string>): string {
    const root = mkdtempSync(join(tmpdir(), 'build-'))

    for (const [path, content] of Object.entries(files)) {
      mkdirSync(join(root, path, '..'), { recursive: true })
      writeFileSync(join(root, path), content)
    }

    return root
  }

  it('accepts the free icons and their catalogue', () => {
    const root = build({
      'icons/7.3.1-free/solid/rocket.svg': '<svg><!--! Font Awesome Free 7.3.1 by @fontawesome --></svg>',
      'icons/7.3.1-free/catalog.json': '{"version":"7.3.1-free","icons":[]}',
      '_nuxt/app.js': '"Font Awesome Pro"'
    })

    expect(findProInBuild(root)).toEqual({ checked: 2, found: [] })
  })

  it('finds Pro icons by their header, their folder and their catalogue', () => {
    const root = build({
      'icons/7.3.1/solid/rocket.svg': '<svg><!--! Font Awesome Pro 7.3.1 by @fontawesome --></svg>',
      'icons/7.3.1/duotone-light/bug.svg': '<svg></svg>',
      'icons/7.3.1/catalog.json': '{"version":"7.3.1","icons":[]}',
      'icons-pro/7.3.1/LICENSE.txt': 'x'
    })

    expect(findProInBuild(root).found.sort()).toEqual([
      'icons-pro/7.3.1/LICENSE.txt', 'icons/7.3.1/catalog.json', 'icons/7.3.1/duotone-light/bug.svg', 'icons/7.3.1/solid/rocket.svg'
    ])
  })

  // The step of CI and deployment itself: what counts there is the exit code, not the list.
  it.each([
    ['only free icons', {}, 0],
    ['one Pro icon', { 'icons/7.3.1-free/solid/bug.svg': '<svg><!--! Font Awesome Pro 7.3.1 by @fontawesome --></svg>' }, 1],
    ['the folder of the server in the build', { 'icons-pro/7.3.1/LICENSE.txt': 'x' }, 1]
  ])('npm run icons:check-build with %s', (_, files, status) => {
    const root = build({
      '.output/public/icons/7.3.1-free/solid/rocket.svg': '<svg><!--! Font Awesome Free 7.3.1 by @fontawesome --></svg>',
      'scripts/placeholder.txt': '',
      ...Object.fromEntries(Object.entries(files).map(([path, content]) => [`.output/public/${path}`, content]))
    })
    copyFileSync(join(__dirname, '../../scripts/check-no-pro-assets.mjs'), join(realpathSync(root), 'scripts/check.mjs'))

    expect(spawnSync(process.execPath, [join(realpathSync(root), 'scripts/check.mjs'), '--build']).status).toBe(status)
  })

  it('runs in the deployment after the build and before the archive, which fetches no Pro icons', () => {
    const workflow = readFileSync(join(__dirname, '../../../.github/workflows/deploy.yml'), 'utf8')
    const check = workflow.indexOf('run: npm run icons:check-build')

    expect(check).toBeGreaterThan(workflow.indexOf('run: npm run build'))
    expect(check).toBeLessThan(workflow.indexOf('name: Build information for deploy.sh'))
    expect(workflow).not.toContain('icons:fetch')
    expect(workflow).not.toContain('ICONS_REQUIRE_PRO')
  })
})
