// What the manual must cover (Auftrag 54 C), read from the code: the pages of the app, the rights, the entries of the
// command palette (their ids) and the tools of the MCP server. Where each of them is written comes from the configuration
// of the app (handbuch/config.mjs, «inventory»), so this file knows no path of the app (Auftrag 157).
import { readdirSync, readFileSync, statSync } from 'node:fs'
import { join, relative } from 'node:path'

/** Files below a folder, recursively. */
function files(dir, extension) {
  return readdirSync(dir).flatMap((name) => {
    const path = join(dir, name)

    return statSync(path).isDirectory() ? files(path, extension) : (name.endsWith(extension) ? [path] : [])
  })
}

/**
 * The inventory of one app.
 *
 * @param {{ root: string, config: { inventory: { pages: string[], rights: string[], commands: { folders: string[], files: string[] }, tools: string[] } }, manual: ReturnType<typeof import('./build.mjs').createManual> }} options
 */
export function createInventory({ root, config, manual }) {
  const sources = config.inventory

  /** Routes of the pages as the chapters write them: /projects/[id]/kanban, / for index.vue. */
  function pages() {
    return sources.pages.map(folder => join(root, folder)).flatMap(dir => files(dir, '.vue').map((path) => {
      const route = `/${relative(dir, path).replace(/\.vue$/, '').replace(/(^|\/)index$/, '')}`

      return route === '/' ? '/' : route.replace(/\/$/, '')
    })).sort()
  }

  /** Values of the rights: task.create, users.manage, … */
  function rights() {
    const source = sources.rights.map(path => readFileSync(join(root, path), 'utf8')).join('\n')

    return [...source.matchAll(/case [A-Z_]+ = '([a-zA-Z.]+)';/g)].map(match => match[1]).sort()
  }

  /** Ids of the entries of the command palette: in the files of the configuration and every useCommands(…) of a page. */
  function commands() {
    const folders = sources.commands.folders.map(folder => join(root, folder))
    const found = folders.flatMap(folder => files(folder, '.vue').concat(files(folder, '.ts'))).filter((path) => {
      const text = readFileSync(path, 'utf8')

      return text.includes('useCommands(') || sources.commands.files.some(end => path.endsWith(end))
    })
    const ids = new Set()

    for (const path of found) {
      for (const match of readFileSync(path, 'utf8').matchAll(/\bid: '([a-z][a-z0-9-]+)'/g)) {
        ids.add(match[1])
      }
    }

    return [...ids].sort()
  }

  /** Names of the tools of the MCP server. */
  function tools() {
    return sources.tools.flatMap(path => JSON.parse(readFileSync(join(root, path), 'utf8')).map(tool => tool.name)).sort()
  }

  /** Everything as "kind name" lines: page /admin/users, right users.manage, command page-users, tool list_tasks. */
  function inventory() {
    return [
      ...pages().map(name => `page ${name}`),
      ...rights().map(name => `right ${name}`),
      ...commands().map(name => `command ${name}`),
      ...tools().map(name => `tool ${name}`)
    ]
  }

  /** What the chapters mention, as the same lines (from the German chapters; the English ones are kept equal by a test). */
  function mentioned(chapters = manual.buildManual().chapters.de) {
    const lines = new Set()

    for (const chapter of chapters) {
      chapter.fields.pages.forEach(name => lines.add(`page ${name}`))
      chapter.fields.tools.forEach(name => lines.add(`tool ${name}`))
      chapter.fields.commands.forEach(name => lines.add(`command ${name}`))

      if (chapter.fields.right) {
        lines.add(`right ${chapter.fields.right}`)
      }
    }

    return lines
  }

  /** The lines of handbuch/ohne-kapitel.txt (comments and empty lines left out). */
  function withoutChapter() {
    return readFileSync(join(root, 'handbuch/ohne-kapitel.txt'), 'utf8').split('\n').map(line => line.trim()).filter(line => line && !line.startsWith('#'))
  }

  /** What no chapter mentions yet, in the form of handbuch/ohne-kapitel.txt. */
  function missing() {
    const done = mentioned()

    return inventory().filter(line => !done.has(line))
  }

  return { commands, inventory, mentioned, missing, pages, rights, tools, withoutChapter }
}
