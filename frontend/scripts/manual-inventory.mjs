// What the manual of this app must cover, with the sources in handbuch/config.mjs (scripts/manual/inventory.mjs).
//
// `node scripts/manual-inventory.mjs` prints what no chapter mentions yet, in the form of handbuch/ohne-kapitel.txt.
import { fileURLToPath } from 'node:url'
import config from '../../handbuch/config.mjs'
import { manual, ROOT } from './manual.mjs'
import { createInventory } from './manual/inventory.mjs'

const read = createInventory({ root: ROOT, config, manual })

export const { commands, inventory, mentioned, pages, rights, tools, withoutChapter } = read

if (process.argv[1] && fileURLToPath(import.meta.url) === process.argv[1]) {
  read.missing().forEach(line => console.log(line))
}
