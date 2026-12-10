/**
 * Which state of the app runs (Auftrag 96 D): «1.1 · Build 412 · a1b2c3d». The frontend reads /build.json (written by
 * scripts/build-info.mjs), the backend reports the same fields in /status.
 */
export interface BuildInfo {
  version: string | null
  build: string
  shortSha: string | null
  builtAt: string | null
  environment: string | null
}

/** A build.json or the build object of /status, checked; null if it is not one. */
export function parseBuildInfo(data: unknown): BuildInfo | null {
  if (!data || typeof data !== 'object') return null
  const value = data as Record<string, unknown>
  const text = (key: string): string | null => (typeof value[key] === 'string' && value[key] !== '' ? value[key] as string : null)
  const build = text('build')
  if (!build) return null

  return { version: text('version'), build, shortSha: text('shortSha'), builtAt: text('builtAt'), environment: text('environment') }
}

/** «Build 412 · a1b2c3d»; the word comes from the caller (translated). */
export function buildLabel(info: Pick<BuildInfo, 'build' | 'shortSha'>, word: string): string {
  return info.shortSha ? `${word} ${info.build} · ${info.shortSha}` : `${word} ${info.build}`
}

/** «1.1 · Build 412 · a1b2c3d», for error reports; without a version only the build. */
export function buildIdentifier(info: BuildInfo, word: string): string {
  return info.version ? `${info.version} · ${buildLabel(info, word)}` : buildLabel(info, word)
}

/** Frontend and backend on different commits: only when both are known (a local "-dirty" counts by its commit). */
export function buildsDiffer(frontend: BuildInfo | null, backend: BuildInfo | null): boolean {
  const commit = (info: BuildInfo | null): string | null => info?.shortSha?.replace(/-dirty$/, '') ?? null
  const a = commit(frontend)
  const b = commit(backend)

  return a !== null && b !== null && a !== b
}
