import { readFileSync } from 'node:fs'
import { resolve } from 'node:path'
import { describe, expect, it } from 'vitest'
import { parseRefs, searchHitRoute } from '../../app/utils/refs'

/** The same cases as the backend parser (backend/tests/Fixtures/refs.json): the two must not drift apart. */
const file = JSON.parse(readFileSync(resolve(__dirname, '../../../backend/tests/Fixtures/refs.json'), 'utf8')) as {
  cases: { name: string, input: string, withProject: boolean, refs: [string, number][] }[]
}

describe('parseRefs', () => {
  it.each(file.cases.map(entry => [entry.name, entry] as const))('%s', (_name, entry) => {
    expect(parseRefs(entry.input, entry.withProject).map(ref => [ref.prefix, ref.number])).toEqual(entry.refs)
  })
})

describe('searchHitRoute', () => {
  const hit = (kind: string, extra: Record<string, unknown> = {}) => ({ kind, id: '7', projectId: '3', trashed: false, ...extra })

  it('leads each kind to its place', () => {
    expect(searchHitRoute(hit('task'))).toBe('/projects/3?task=7')
    expect(searchHitRoute(hit('todo'))).toBe('/projects/3?todo=7&focus=1')
    expect(searchHitRoute(hit('milestone'))).toBe('/projects/3#milestone-7')
    expect(searchHitRoute(hit('project', { projectId: '7' }))).toBe('/projects/7')
    expect(searchHitRoute(hit('idea', { projectId: null }))).toBe('/ideas?idea=7')
    expect(searchHitRoute(hit('document'))).toBe('/projects/3/documents/7')
  })

  it('leads a deleted thing to the trash that holds it', () => {
    expect(searchHitRoute(hit('task', { trashed: true }))).toBe('/projects/3/trash')
    expect(searchHitRoute(hit('document', { trashed: true }))).toBe('/projects/3/trash')
    expect(searchHitRoute(hit('project', { trashed: true }))).toBe('/trash')
    expect(searchHitRoute(hit('idea', { trashed: true }))).toBe('/trash')
  })
})

describe('searchTypePolicies', () => {
  it('keeps a hit by its reference, because a task and a todo can share an id', async () => {
    const { searchTypePolicies } = await import('../../app/utils/refs')

    expect(searchTypePolicies.SearchHit.keyFields).toEqual(['ref'])
  })
})
