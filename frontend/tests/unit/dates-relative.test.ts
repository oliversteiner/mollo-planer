import { describe, expect, it } from 'vitest'
import { formatRelative } from '../../app/utils/dates'

describe('formatRelative', () => {
  const now = new Date('2026-12-09T12:00:00Z')

  it('picks the unit that fits', () => {
    expect(formatRelative('2026-12-09T10:00:00Z', 'de-CH', now)).toContain('2')
    expect(formatRelative('2026-12-09T10:00:00Z', 'de-CH', now)).toMatch(/Std/)
    expect(formatRelative('2026-12-09T11:30:00Z', 'de-CH', now)).toMatch(/Min/)
    expect(formatRelative('2026-12-06T12:00:00Z', 'en', now)).toBe('3 days ago')
  })

  it('reads "now" under a minute', () => {
    expect(formatRelative('2026-12-09T11:59:40Z', 'en', now)).toBe('now')
  })
})
