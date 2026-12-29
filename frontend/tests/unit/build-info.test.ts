import { describe, expect, it } from 'vitest'
import { buildIdentifier, buildLabel, builtAtLabel, buildsDiffer, environmentLabel, isNewBuild, parseBuildInfo } from '../../app/utils/build-info'
// @ts-expect-error plain ESM script without types
import { buildInfo, currentVersionNumber } from '../../scripts/build-info.mjs'

const SHA = 'a1b2c3d4e5f60718293a4b5c6d7e8f9012345678'
const versionFile = { versions: [
  { major: 1, minor: 0, status: 'veröffentlicht' },
  { major: 1, minor: 1, status: 'veröffentlicht' },
  { major: 1, minor: 2, status: 'geplant' }
] }
const now = new Date('2026-12-10T08:00:00Z')

describe('scripts/build-info.mjs', () => {
  it('takes the current version like the interface', () => {
    expect(currentVersionNumber(versionFile)).toBe('1.1')
    expect(currentVersionNumber({ versions: [] })).toBeNull()
  })

  it('writes the run number and commit of the CI', () => {
    const env = { BUILD_NUMBER: '412', BUILD_SHA: SHA, BUILD_REF: 'dev', BUILD_ENVIRONMENT: 'test' }
    expect(buildInfo({ versionFile, env, now })).toEqual({
      version: '1.1', build: '412', sha: SHA, shortSha: 'a1b2c3d', builtAt: '2026-12-10T08:00:00.000Z', ref: 'dev', environment: 'test'
    })
  })

  it('falls back to dev and the git commit without the CI, with -dirty', () => {
    const info = buildInfo({ versionFile, env: {}, git: { sha: SHA, dirty: true }, now })
    expect(info.build).toBe('dev')
    expect(info.shortSha).toBe('a1b2c3d-dirty')
    expect(info.environment).toBe('local')
  })

  it('says unbekannt without git, and ignores an invalid CI sha', () => {
    expect(buildInfo({ versionFile, env: { BUILD_NUMBER: '412', BUILD_SHA: 'nope' }, now }).shortSha).toBe('unbekannt')
  })
})

describe('build identifier', () => {
  const info = parseBuildInfo({ version: '1.1', build: '412', shortSha: 'a1b2c3d', builtAt: '2026-12-10T08:00:00Z', environment: 'test' })!

  it('formats the label and the copied identifier', () => {
    expect(buildLabel(info, 'Build')).toBe('Build 412 · a1b2c3d')
    expect(buildIdentifier(info, 'Build')).toBe('1.1 · Build 412 · a1b2c3d')
    expect(buildIdentifier({ ...info, version: null, shortSha: null }, 'Build')).toBe('Build 412')
  })

  it('refuses what is not a build', () => {
    expect(parseBuildInfo(null)).toBeNull()
    expect(parseBuildInfo('x')).toBeNull()
    expect(parseBuildInfo({ shortSha: 'a1b2c3d' })).toBeNull()
  })

  it('warns only when both commits are known and differ', () => {
    expect(buildsDiffer(info, { ...info })).toBe(false)
    expect(buildsDiffer(info, { ...info, shortSha: 'ffffff0' })).toBe(true)
    expect(buildsDiffer(info, null)).toBe(false)
    expect(buildsDiffer({ ...info, shortSha: 'a1b2c3d-dirty' }, info)).toBe(false)
  })

  it('shows the environment only when it is not production', () => {
    expect(environmentLabel('production')).toBeNull()
    expect(environmentLabel(null)).toBeNull()
    expect(environmentLabel('test')).toBe('TEST')
  })

  it('formats the build date, with a fallback for a missing or invalid date', () => {
    const t = (key: string, values?: Record<string, unknown>) => `${key}:${values?.date ?? ''}`
    expect(builtAtLabel(null, 'de-CH', t)).toBe('build.unknownDate:')
    expect(builtAtLabel('nonsense', 'de-CH', t)).toBe('build.unknownDate:')
    expect(builtAtLabel('2026-12-10T08:00:00Z', 'de-CH', t)).toMatch(/^build\.builtAt:.*2026/)
  })
})

describe('a new version (Auftrag 115 B)', () => {
  const loaded = parseBuildInfo({ build: '412', shortSha: 'a1b2c3d' })

  it('is not there when the server has the same build', () => {
    expect(isNewBuild(loaded, { build: '412', shortSha: 'a1b2c3d' })).toBe(false)
  })

  it.each([{ build: '413', shortSha: 'a1b2c3d' }, { build: '412', shortSha: 'f00dbee' }])('is there for another build or commit %o', (answer) => {
    expect(isNewBuild(loaded, answer)).toBe(true)
  })

  it.each([null, '<!doctype html>', {}, { shortSha: 'f00dbee' }])('stays silent for an answer that is no build.json: %o', (answer) => {
    expect(isNewBuild(loaded, answer)).toBe(false)
  })

  it('stays silent when the loaded build is unknown', () => {
    expect(isNewBuild(null, { build: '413' })).toBe(false)
  })
})
