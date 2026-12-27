// Packs the command line tool (tools/planer, `mollo-planer`) into the build (Auftrag 79 A): .output/public/cli/
// mollo-planer.tgz, installed with `npm i -g <planer>/cli/mollo-planer.tgz`, and cli/version.json, which the tool reads
// to find the MCP server (from NUXT_PUBLIC_API_BASE, like scripts/mcp-address.mjs) and to see that a newer build is
// there. The version of the tool is the version of the Planer (the highest released one in app/data/versions.json).
// No dependencies, nothing to compile: the package runs with Node 20 or newer. Runs after every build (`postbuild`).
import { execFileSync } from 'node:child_process'
import { cpSync, mkdirSync, mkdtempSync, readFileSync, renameSync, rmSync, writeFileSync } from 'node:fs'
import { tmpdir } from 'node:os'
import { basename, join } from 'node:path'
import { fileURLToPath } from 'node:url'

const RELEASED = 'veröffentlicht'

/** The version of the Planer as semver: the highest released «major.minor», with patch 0. */
export function planerVersion(versionFile) {
  const released = (versionFile.versions ?? [])
    .filter(version => version.status === RELEASED)
    .sort((a, b) => b.major - a.major || b.minor - a.minor)

  return released.length ? `${released[0].major}.${released[0].minor}.0` : '0.0.0'
}

/** The contents of cli/version.json; mcpUrl only when the address of the API is known. */
export function versionInfo({ version, build, apiBase }) {
  const api = (apiBase ?? '').trim().replace(/\/+$/, '')

  return /^https?:\/\//.test(api) ? { version, build, mcpUrl: `${api}/mcp` } : { version, build }
}

const isMain = process.argv[1] && fileURLToPath(import.meta.url) === process.argv[1]

if (isMain) {
  if (!process.env.NUXT_PUBLIC_API_BASE) {
    try {
      process.loadEnvFile(fileURLToPath(new URL('../.env', import.meta.url)))
    } catch {
      // No .env: version.json goes without the address of the MCP server (the warning says so).
    }
  }

  const source = fileURLToPath(new URL('../../tools/planer', import.meta.url))
  const output = fileURLToPath(new URL('../.output/public/cli', import.meta.url))
  const versions = JSON.parse(readFileSync(fileURLToPath(new URL('../app/data/versions.json', import.meta.url)), 'utf8'))
  const version = planerVersion(versions)
  const build = new Date().toISOString()
  const work = mkdtempSync(join(tmpdir(), 'mollo-planer-cli-'))

  try {
    const pkg = join(work, 'package')
    cpSync(source, pkg, { recursive: true, filter: path => !['node_modules', 'test', 'scripts'].includes(basename(path)) })
    // core/validate-planer.mjs reads the format's schema; in the repository it is in spec/, outside tools/planer.
    mkdirSync(join(pkg, 'spec'), { recursive: true })
    cpSync(fileURLToPath(new URL('../../spec/planer-v2.schema.json', import.meta.url)), join(pkg, 'spec/planer-v2.schema.json'))
    // core/richtext.mjs only points to the parser of the manual; the package has the parser itself.
    cpSync(fileURLToPath(new URL('./manual/markdown.mjs', import.meta.url)), join(pkg, 'core/richtext.mjs'))
    const manifest = JSON.parse(readFileSync(join(pkg, 'package.json'), 'utf8'))
    writeFileSync(join(pkg, 'package.json'), `${JSON.stringify({ ...manifest, version }, null, 2)}\n`)
    writeFileSync(join(pkg, 'build.json'), `${JSON.stringify({ version, build }, null, 2)}\n`)

    const file = execFileSync('npm', ['pack', '--silent', '--pack-destination', work], { cwd: pkg, encoding: 'utf8' }).trim().split('\n').pop()
    rmSync(output, { recursive: true, force: true })
    mkdirSync(output, { recursive: true })
    renameSync(join(work, file), join(output, 'mollo-planer.tgz'))

    const info = versionInfo({ version, build, apiBase: process.env.NUXT_PUBLIC_API_BASE })
    writeFileSync(join(output, 'version.json'), `${JSON.stringify(info, null, 2)}\n`)
    if (!info.mcpUrl) {
      console.warn('cli-pack: NUXT_PUBLIC_API_BASE is not set, cli/version.json has no address of the MCP server.')
    }
    console.log(`cli-pack: mollo-planer ${version} → .output/public/cli/mollo-planer.tgz`)
  } finally {
    rmSync(work, { recursive: true, force: true })
  }
}
