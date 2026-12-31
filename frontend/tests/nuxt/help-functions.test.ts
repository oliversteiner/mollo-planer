import { readdirSync, readFileSync } from 'node:fs'
import { join } from 'node:path'
import { describe, expect, it } from 'vitest'
import { functionDoneBy, HELP_FUNCTIONS, HELP_MUTATIONS } from '~/help/functions'
import { helpAnchor, helpLink, manualChapters } from '~/utils/manual'
import { isAllowedLink, isManualLink } from '~/utils/rich-text'
import { helpAnchor as buildAnchor, ROOT } from '../../scripts/manual.mjs'
import { functions } from '../../scripts/manual-inventory.mjs'

/**
 * The ids of the functions (Auftrag 94): the same in the list, at the elements of the app, in the events and in the manual.
 * That every id has a chapter or stands in handbuch/ohne-kapitel.txt is tested with the other gaps in manual.test.ts.
 */
const APP = join(ROOT, 'frontend/app')
const ids = Object.keys(HELP_FUNCTIONS)

function sources(dir = APP): { path: string, text: string }[] {
  return readdirSync(dir, { withFileTypes: true }).flatMap((entry) => {
    const path = join(dir, entry.name)

    if (entry.isDirectory()) {
      return ['data', 'generated'].includes(entry.name) ? [] : sources(path)
    }

    return /\.(vue|ts)$/.test(entry.name) ? [{ path, text: readFileSync(path, 'utf8') }] : []
  })
}

const files = sources()
const constants = new Map(files.flatMap(({ text }) => [...text.matchAll(/const (HELP_[A-Z_]+) = '([^']+)'/g)].map(match => [match[1]!, match[2]!] as const)))

/** The ids at the elements: written out, by a constant, or as a text in the expression. */
const atElements = new Set(files.flatMap(({ text }) => [
  ...[...text.matchAll(/\sdata-help="([^"]+)"/g)].map(match => match[1]!),
  ...[...text.matchAll(/\s:data-help="([^"]+)"/g)].flatMap(match => [
    ...[...match[1]!.matchAll(/HELP_[A-Z_]+/g)].map(name => constants.get(name[0]) ?? name[0]),
    ...[...match[1]!.matchAll(/\? '([^']+)'/g)].map(text => text[1]!)
  ])
]))

describe('ids of the functions', () => {
  it('are area.action; the older ones keep their form', () => {
    expect(ids.filter(id => !/^[a-z-]+\.[a-z-]+$/.test(id))).toEqual(['idea.adoptLabels', 'ideas-project-filter', 'agent.storeToken', 'system.copyBuild'])
  })

  it('are all at an element of the app, and no element has one that is not in the list', () => {
    expect(ids.filter(id => !atElements.has(id)), 'no element has data-help').toEqual([])
    expect([...atElements].filter(id => !ids.includes(id)), 'not in help/functions.ts').toEqual([])
  })

  it('have an event each: the answer of a mutation or a call of helpDone', () => {
    const called = new Set(files.filter(({ path }) => !path.endsWith('help-done.ts')).flatMap(({ text }) => [...text.matchAll(/helpDone\((?:'([^']+)'|(HELP_[A-Z_]+))\)/g)].map(match => match[1] ?? constants.get(match[2]!))))
    const byAnswer = new Set<string>([...Object.values(HELP_MUTATIONS), 'plan.import', 'idea.adjust'])

    expect(ids.filter(id => !called.has(id) && !byAnswer.has(id))).toEqual([])
  })

  it('become different anchors, by the same rule in the app and in the build', () => {
    expect(new Set(ids.map(helpAnchor)).size).toBe(ids.length)
    expect(ids.map(id => buildAnchor(id))).toEqual(ids.map(helpAnchor))
    expect(functions()).toEqual([...ids].sort())
  })
})

describe('done by the answer of a mutation', () => {
  it('knows only operations that exist', () => {
    const operations = files.flatMap(({ text }) => [...text.matchAll(/\bmutation ([A-Za-z]+)/g)].map(match => match[1]))

    expect(Object.keys(HELP_MUTATIONS).filter(name => !operations.includes(name))).toEqual([])
  })

  it('counts an answer with data, not a failure, a dry run or a refused plan', () => {
    expect(functionDoneBy('CreateTask', {}, { data: { createTask: { id: '1' } } })).toBe('task.create')
    expect(functionDoneBy('CreateTask', {}, { data: null, errors: [{}] })).toBeNull()
    expect(functionDoneBy('CreateTask', {}, { data: { createTask: null }, errors: [{}] })).toBeNull()
    expect(functionDoneBy('AdoptIdea', { dryRun: true }, { data: { adoptIdea: { ok: true } } })).toBeNull()
    expect(functionDoneBy('AdoptIdea', { dryRun: false }, { data: { adoptIdea: { ok: false } } })).toBeNull()
    expect(functionDoneBy('AdoptIdea', { dryRun: false }, { data: { adoptIdea: { ok: true } } })).toBe('idea.adopt')
    expect(functionDoneBy('Projects', {}, { data: { projects: [] } })).toBeNull()
  })

  it('counts the projects of an agent when at least one was taken', () => {
    const answer = (...oks: boolean[]) => ({ data: { setAgentProjects: { results: oks.map(ok => ({ ok })) } } })

    expect(functionDoneBy('SetAgentProjects', {}, answer(false, false))).toBeNull()
    expect(functionDoneBy('SetAgentProjects', {}, answer(false, true))).toBe('agent.set-projects')
  })

  it('tells the uses of the same mutation apart', () => {
    const answer = { data: { importPlan: { ok: true } } }

    expect(functionDoneBy('ImportPlan', { dryRun: false }, answer)).toBe('plan.import')
    expect(functionDoneBy('ImportPlan', { dryRun: false, appendOnly: true }, answer)).toBeNull()
    expect(functionDoneBy('ImportPlan', { dryRun: false, appendOnly: true, ideaId: '3' }, answer)).toBe('idea.adjust')
    expect(functionDoneBy('UpdateTask', { input: { title: 'A' } }, { data: { updateTask: {} } })).toBe('task.edit')
    expect(functionDoneBy('UpdateTask', { input: { commit: 'none' } }, { data: { updateTask: {} } })).toBeNull()
  })
})

describe('helpLink', () => {
  it('leads to the step or section with the anchor, in both languages', () => {
    for (const language of ['de', 'en']) {
      expect(helpLink('task.edit', language)).toBe('/help/task-anlegen#task-edit')
      expect(helpLink('agent.deactivate', language)).toBe('/help/agenten#agent-deactivate')
      expect(manualChapters(language).find(chapter => chapter.id === 'task-anlegen')!.steps[6]!.anchors).toEqual(['task.edit'])
    }
  })

  it('is null for a function without a chapter', () => {
    expect(helpLink('invoice.issue', 'de')).toBeNull()
  })
})

describe('links of the manual', () => {
  it('allows links inside the app only as links of the manual, never in what people write', () => {
    expect(isManualLink('/help/task-anlegen#task-create')).toBe(true)
    expect(isManualLink('/help/../admin')).toBe(false)
    expect(isManualLink('//help/x')).toBe(false)
    expect(isAllowedLink('/help/task-anlegen')).toBe(false)
  })
})
