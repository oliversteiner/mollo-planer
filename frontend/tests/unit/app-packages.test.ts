import { describe, expect, it } from 'vitest'
import { fileURLToPath } from 'node:url'
import { appPackages, packagesIn } from '../../scripts/app-packages.mjs'

describe('packages for the dev server (Auftrag 149)', () => {
  it('finds packages in every form of import', () => {
    expect(packagesIn([
      'import { gql } from \'@apollo/client/core\'',
      'import Default, { type Named } from "diff"',
      'import {',
      '  one,',
      '  two',
      '} from \'ofetch\'',
      'import \'@web.awesome.me/webawesome-pro/dist/components/tag/tag.js\'',
      'const later = () => import(\'@tiptap/vue-3\')'
    ].join('\n'))).toEqual(['@apollo/client/core', 'diff', 'ofetch', '@web.awesome.me/webawesome-pro/dist/components/tag/tag.js', '@tiptap/vue-3'])
  })

  it('leaves out types, files of the app, styles, Vue, Nuxt and Node', () => {
    expect(packagesIn([
      'import type { Editor } from \'@tiptap/core\'',
      'import { a } from \'~/utils/a\'',
      'import { b } from \'./b\'',
      'import { c } from \'#imports\'',
      'import \'@fontsource/x/index.css\'',
      'import { ref } from \'vue\'',
      'import { join } from \'node:path\'',
      'import type { Entry } from \'one\'\nimport { real } from \'two\''
    ].join('\n'))).toEqual(['two'])
  })

  it('finds the editor of the documents, which only its page loads', () => {
    expect(appPackages(fileURLToPath(new URL('../../app', import.meta.url)))).toContain('@tiptap/vue-3')
  })
})
