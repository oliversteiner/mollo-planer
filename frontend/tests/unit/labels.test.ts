import { describe, expect, it } from 'vitest'
import { freeColor, labelInputs, labelProblems, nameFallbacks, newRow, removedLabels, rowFromLabel, shownKey, slugKey, suggestedKey, templateLabelsPlan } from '../../app/utils/labels'

const label = (key: string, de: string, en?: string, extra: Record<string, unknown> = {}) => ({
  key,
  names: [{ locale: 'DE', name: de }, ...(en ? [{ locale: 'EN', name: en }] : [])],
  color: 'RED',
  ...extra
})

describe('label rows', () => {
  it('has a name per language and keeps the key of an existing label', () => {
    const row = rowFromLabel(label('bug', 'Fehler', 'Bug', { category: 'type', taskCount: 3 }))

    expect(row).toMatchObject({ key: 'bug', names: { DE: 'Fehler', EN: 'Bug' }, category: 'type', color: 'RED', taskCount: 3 })
    expect(rowFromLabel(label('x', 'Nur Deutsch')).names).toEqual({ DE: 'Nur Deutsch', EN: '' })
  })

  it('sends a key only for a label that exists, and only the names that are filled in', () => {
    const existing = rowFromLabel(label('bug', 'Fehler', 'Bug'))
    const added = newRow([existing])
    added.names.DE = '  Neu '

    expect(labelInputs([existing, added])).toEqual([
      { key: 'bug', names: [{ locale: 'DE', name: 'Fehler' }, { locale: 'EN', name: 'Bug' }], category: null, color: 'RED' },
      { names: [{ locale: 'DE', name: 'Neu' }], category: null, color: expect.any(String) }
    ])
  })

  it('gives a new label the first colour not used yet, in the category of the one above', () => {
    const rows = [rowFromLabel({ ...label('a', 'A'), color: 'RED', category: 'Phase' })]

    expect(freeColor(rows)).toBe('ORANGE')
    expect(newRow(rows)).toMatchObject({ category: 'Phase', color: 'ORANGE', names: { DE: '', EN: '' } })
  })

  it('asks only for a key or a name, and finds what stands twice', () => {
    const fresh = (keyDraft: string, name = '') => ({ ...label('', name), key: undefined, keyDraft })
    const problems = (rows: Parameters<typeof labelProblems>[0]) => labelProblems(rows, 'EN').map(problem => `${problem.kind} ${problem.uids.length}`)
    const rows = (...items: ReturnType<typeof fresh>[]) => items.map(item => ({ ...rowFromLabel(item), key: item.key, keyDraft: item.keyDraft }))

    expect(problems(rows(fresh('solo')))).toEqual([])
    expect(problems(rows(fresh('', 'Nur Deutsch')))).toEqual([])
    expect(problems(rows(fresh('')))).toEqual(['keyMissing 1'])
    expect(problems(rows(fresh('Spons!')))).toEqual(['keyInvalid 1'])
    expect(problems(rows(fresh('a', 'Same'), fresh('a', 'same')))).toEqual(['keyTwice 2', 'nameTwice 2'])
  })

  it('counts the labels and tasks that go when a label is taken out', () => {
    const original = [{ key: 'a', taskCount: 2 }, { key: 'b', taskCount: 0 }, { key: 'c', taskCount: 5 }]
    const rows = [rowFromLabel(label('b', 'B')), { ...newRow([]), names: { DE: 'Neu', EN: '' } }]

    expect(removedLabels(original, rows)).toEqual({ count: 2, tasks: 7 })
    expect(removedLabels(original, [])).toEqual({ count: 3, tasks: 7 })
  })
})

describe('taking over the labels of a template', () => {
  const project = [{ key: 'bug', taskCount: 4 }, { key: 'mine', taskCount: 2 }, { key: 'lonely', taskCount: 0 }]
  const template = [{ key: 'bug' }, { key: 'feature' }]

  it('appends only what is missing', () => {
    expect(templateLabelsPlan(project, template, 'APPEND')).toEqual({ added: 1, updated: 0, kept: 3, removed: 0, total: 4 })
  })

  it('replaces: updates the same keys, keeps used labels, deletes unused ones', () => {
    expect(templateLabelsPlan(project, template, 'REPLACE')).toEqual({ added: 1, updated: 1, kept: 1, removed: 1, total: 3 })
  })

  it('counts the labels without a name in the language of the project', () => {
    expect(nameFallbacks([{ names: [{ locale: 'DE' }] }, { names: [{ locale: 'DE' }, { locale: 'EN' }] }], 'EN')).toBe(1)
  })
})

describe('keys of new labels', () => {
  const row = (de: string, en = '', keyDraft?: string) => ({ ...newRow([]), names: { DE: de, EN: en }, keyDraft })

  it('suggests the key from the English name, else from the required language', () => {
    expect(suggestedKey(row('Über uns', 'About us'), 'DE')).toBe('about_us')
    expect(suggestedKey(row('Über uns'), 'DE')).toBe('uber_uns')
    expect(suggestedKey(row('Straße'), 'DE')).toBe('strasse')
    expect(slugKey('x'.repeat(50))).toHaveLength(40)
  })

  it('shows and sends a typed key, but sends none for the suggestion', () => {
    expect(shownKey(row('Eins', 'One'), 'DE')).toBe('one')
    expect(labelInputs([row('Eins', 'One')])[0]).not.toHaveProperty('key')
    expect(shownKey(row('Eins', 'One', 'urgent'), 'DE')).toBe('urgent')
    expect(labelInputs([row('Eins', 'One', ' urgent ')])[0]).toMatchObject({ key: 'urgent' })
  })

  it('keeps the key of a label that exists', () => {
    const existing = rowFromLabel({ key: 'bug', names: [{ locale: 'DE', name: 'Fehler' }], color: 'RED' })

    expect(shownKey({ ...existing, keyDraft: 'other' }, 'DE')).toBe('bug')
    expect(labelInputs([{ ...existing, keyDraft: 'other' }])[0]).toMatchObject({ key: 'bug' })
  })
})
