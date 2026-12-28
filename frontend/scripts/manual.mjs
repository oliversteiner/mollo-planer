// Builds the manual of this app: the build in scripts/manual/ with the configuration in handbuch/config.mjs.
//
// `npm run manual` runs before every build and before `npm run dev`. The JSON data and public/manual/ are in the
// repository, like the files of /mcp (tests/unit/manual.test.ts keeps them in step with the chapters); the pictures in
// public/help-images/ are copies made here and are not in the repository (the originals are in handbuch/bilder/).
import { dirname, join } from 'node:path'
import { fileURLToPath } from 'node:url'
import config from '../../handbuch/config.mjs'
import { readLocales } from './locales.mjs'
import { createManual } from './manual/build.mjs'

export { SECTIONS } from './manual/build.mjs'

export const ROOT = join(dirname(fileURLToPath(import.meta.url)), '../..')
export const manual = createManual({ root: ROOT, config, locales: readLocales() })
export const { buildManual, languages: LANGUAGES, picturePath, readChapter } = manual

if (process.argv[1] && fileURLToPath(import.meta.url) === process.argv[1]) {
  const { errors, gaps, files, images } = manual.writeManual()

  if (errors.length > 0) {
    console.error('The manual has errors:')
    errors.forEach(error => console.error(`  ${error}`))
    process.exit(1)
  }

  console.log(`Manual: ${files} files, ${images} pictures.`)
  gaps.forEach(gap => console.log(`  ${gap}: shown in English`))
}
