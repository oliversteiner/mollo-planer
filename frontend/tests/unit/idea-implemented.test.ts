import { describe, expect, it } from 'vitest'
import { implementedDay, isImplemented, referenceUrl } from '../../app/utils/idea-implemented'

const idea = { status: 'ADOPTED', adoptedAt: null, implementedAt: null, implementedRef: null, todos: [] }

describe('what an idea was implemented with (Auftrag 110)', () => {
  it('takes the given day, otherwise the day of the adoption', () => {
    expect(implementedDay({ ...idea, implementedAt: '2026-12-15', adoptedAt: '2026-12-14T12:00:00+00:00' })).toBe('2026-12-15')
    expect(implementedDay({ ...idea, adoptedAt: '2026-12-14T12:00:00+00:00' })).toBe('2026-12-14')
    expect(implementedDay(idea)).toBeNull()
  })

  it('needs the status adopted and a todo or a reference', () => {
    expect(isImplemented(idea)).toBe(false)
    expect(isImplemented({ ...idea, todos: [{}] })).toBe(true)
    expect(isImplemented({ ...idea, implementedRef: 'Auftrag 90' })).toBe(true)
    expect(isImplemented({ ...idea, status: 'OPEN', todos: [{}] })).toBe(false)
  })

  it('links only http and https', () => {
    expect(referenceUrl('https://example.org/pull/7')).toBe('https://example.org/pull/7')
    for (const text of ['javascript:alert(1)', 'Auftrag 90', 'https://', 'siehe https://example.org', 'data:text/html,x']) {
      expect(referenceUrl(text)).toBeNull()
    }
  })
})
