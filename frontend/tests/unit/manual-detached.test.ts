import { readdirSync, readFileSync } from 'node:fs'
import { join } from 'node:path'
import { describe, expect, it } from 'vitest'
import planner from '../../../handbuch/config.mjs'
import { ROOT } from '../../scripts/manual.mjs'
// @ts-expect-error plain JavaScript module of the scripts folder
import { createManual } from '../../scripts/manual/build.mjs'
// @ts-expect-error plain JavaScript module of the scripts folder
import { createInventory } from '../../scripts/manual/inventory.mjs'
import pottery from '../fixtures/manual/handbuch/config.mjs'

/**
 * The build of the manual is not tied to the planner (Auftrag 157): a second app with its own areas, right, tool and
 * page builds its manual with its configuration alone.
 */
const root = join(ROOT, 'frontend/tests/fixtures/manual')
const manual = createManual({ root, config: pottery })
const built = manual.buildManual() as { files: Map<string, string>, errors: string[] }

describe('manual of another app', () => {
  it('builds the chapter with its own area, title and labels, and names no area of the planner', () => {
    expect(built.errors).toEqual([])
    expect(JSON.parse(built.files.get('frontend/app/data/manual-areas.json')!)).toEqual(['wheel', 'kiln', 'appendix'])
    expect(JSON.parse(built.files.get('frontend/app/data/manual/en.json')!)[0]).toMatchObject({ id: 'fire-pot', area: 'kiln', right: 'pot.fire' })
    expect(built.files.get('frontend/app/data/manual/de.json')).toContain('Brennen')
    expect(built.files.get('frontend/public/manual/llms.txt')).toContain('# Pottery manual for agents')

    const all = [...built.files.values()].join('\n')
    expect(all).not.toContain('Mollo')
    expect(planner.areas.filter((area: string) => all.includes(`"${area}"`))).toEqual([])
  })

  it('refuses an area of the planner', () => {
    const other = createManual({ root, config: { ...pottery, areas: ['wheel'] } })

    expect(other.buildManual().errors.join(' ')).toContain('unknown area kiln')
  })

  it('reads its own pages, rights, commands and tools', () => {
    const inventory = createInventory({ root, config: pottery, manual })

    expect(inventory.inventory()).toEqual(['page /', 'page /pots/[id]', 'right pot.fire', 'command pot-fire', 'tool fire_pot'])
    expect(inventory.missing()).toEqual(inventory.withoutChapter())
  })
})

describe('the build itself', () => {
  it('names no path, area or name of the planner', () => {
    for (const file of readdirSync(join(ROOT, 'frontend/scripts/manual'))) {
      const code = readFileSync(join(ROOT, 'frontend/scripts/manual', file), 'utf8')

      expect(code, file).not.toMatch(/tools\/planer|backend\/|Mollo/)
      // «agents» is also the section «For agents» of every chapter.
      expect(planner.areas.filter((area: string) => area !== 'agents' && code.includes(`'${area}'`)), file).toEqual([])
    }
  })
})
