import { describe, expect, it } from 'vitest'
import { suggestPlanLocale } from '../../app/utils/plan-locale'

describe('suggestPlanLocale (Auftrag 170)', () => {
  it.each([['de', 'DE'], ['en', 'EN'], ['fr', 'EN'], ['it', 'EN']])('suggests for the interface %s the project language %s', (ui, expected) => {
    expect(suggestPlanLocale(ui)).toBe(expected)
  })
})
