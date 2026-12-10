// Writes public/build.json (Auftrag 96 A): which state of the app runs, «1.1 · Build 412 · a1b2c3d». In the CI the deploy
// job passes BUILD_NUMBER (github.run_number), BUILD_SHA, BUILD_REF and BUILD_ENVIRONMENT; the deploy job also puts the
// same file as BUILD.json into the archive for deploy/deploy.sh. Without the CI (npm run dev, a build by hand) the build is
// "dev" and the commit comes from git, with "-dirty" for uncommitted changes; without git it is "unbekannt".
// No secrets, no host names. The file is in .gitignore. Runs before every build and before `npm run dev`.
import { execFileSync } from 'node:child_process'
import { readFileSync, writeFileSync } from 'node:fs'
import { fileURLToPath } from 'node:url'

const RELEASED = 'veröffentlicht'
const UNKNOWN = 'unbekannt'

/** The current version «major.minor»: the highest released one (the same rule as currentVersion in app/utils/versions.ts). */
export function currentVersionNumber(versionFile) {
  const released = (versionFile.versions ?? [])
    .filter(version => version.status === RELEASED)
    .sort((a, b) => b.major - a.major || b.minor - a.minor)

  return released.length ? `${released[0].major}.${released[0].minor}` : null
}

/**
 * The contents of build.json. env: the environment variables; git: { sha, dirty } or null without git.
 */
export function buildInfo({ versionFile, env = {}, git = null, now = new Date() }) {
  const version = currentVersionNumber(versionFile)
  const ciSha = (env.BUILD_SHA ?? '').trim().toLowerCase()

  if (/^[0-9a-f]{40}$/.test(ciSha) && /^\d+$/.test((env.BUILD_NUMBER ?? '').trim())) {
    return {
      version,
      build: env.BUILD_NUMBER.trim(),
      sha: ciSha,
      shortSha: ciSha.slice(0, 7),
      builtAt: now.toISOString(),
      ref: (env.BUILD_REF ?? '').trim() || null,
      environment: (env.BUILD_ENVIRONMENT ?? '').trim() || null
    }
  }

  const sha = git?.sha ?? null

  return {
    version,
    build: 'dev',
    sha,
    shortSha: sha ? `${sha.slice(0, 7)}${git.dirty ? '-dirty' : ''}` : UNKNOWN,
    builtAt: now.toISOString(),
    ref: null,
    environment: 'local'
  }
}

function readGit(cwd) {
  try {
    const sha = execFileSync('git', ['rev-parse', 'HEAD'], { cwd, encoding: 'utf8', stdio: ['ignore', 'pipe', 'ignore'] }).trim()
    const status = execFileSync('git', ['status', '--porcelain', '--untracked-files=no'], { cwd, encoding: 'utf8', stdio: ['ignore', 'pipe', 'ignore'] })

    return /^[0-9a-f]{40}$/.test(sha) ? { sha, dirty: status.trim() !== '' } : null
  } catch {
    return null
  }
}

const isMain = process.argv[1] && fileURLToPath(import.meta.url) === process.argv[1]

if (isMain) {
  const versionFile = JSON.parse(readFileSync(fileURLToPath(new URL('../app/data/versions.json', import.meta.url)), 'utf8'))
  const info = buildInfo({ versionFile, env: process.env, git: readGit(fileURLToPath(new URL('..', import.meta.url))) })
  const target = process.argv[2] ?? fileURLToPath(new URL('../public/build.json', import.meta.url))
  writeFileSync(target, `${JSON.stringify(info, null, 2)}\n`)
  console.log(`build.json: ${info.version ?? '?'} · Build ${info.build} · ${info.shortSha}`)
}
