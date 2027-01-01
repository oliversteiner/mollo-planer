// The npm packages the app imports, for `vite.optimizeDeps.include` in nuxt.config.ts (Auftrag 149). Without the list the dev
// server finds the packages of a page on its first visit, bundles them and reloads the page: what was typed is gone, and the
// first browser tests of a cold server fail. Read from the code, so the list cannot go stale. No effect on the build.
import { readdirSync, readFileSync } from 'node:fs'
import { join } from 'node:path'

const IMPORT = /^\s*(?:import|export)\s+(?!type\b)(?:[\w*{][^'";]*?\sfrom\s+)?['"]([^'"]+)['"]|\bimport\(\s*['"]([^'"]+)['"]\s*\)/gm

/** The packages (with their path) a source file imports: no types, no files of the app, no styles, nothing of Nuxt or Node. */
export function packagesIn(source) {
  return [...source.matchAll(IMPORT)]
    .map(match => match[1] ?? match[2])
    .filter(name => !/^(?:[.~#/]|@\/|node:|vue$|vue-router$|nuxt)/.test(name) && !/\.(?:css|svg|json)$/.test(name))
}

/** All packages of the .vue and .ts files below the folders, each once. */
export function appPackages(...folders) {
  const files = folders.flatMap(folder => readdirSync(folder, { recursive: true, withFileTypes: true }))
    .filter(entry => entry.isFile() && /\.(?:vue|ts)$/.test(entry.name))
    .map(entry => join(entry.parentPath, entry.name))

  return [...new Set(files.flatMap(file => packagesIn(readFileSync(file, 'utf8'))))].sort()
}
