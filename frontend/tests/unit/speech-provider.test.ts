import { describe, expect, it } from 'vitest'
import { speechProvider } from '../../app/composables/useSpeechInput'

describe('speechProvider (Auftrag 121 A-19)', () => {
  it('names who recognizes the speech in the browser', () => {
    expect(speechProvider('Mozilla/5.0 (Macintosh) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.0 Safari/605.1.15')).toBe('Apple')
    expect(speechProvider('Mozilla/5.0 (Macintosh) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/130.0 Safari/537.36')).toBe('Google')
    expect(speechProvider('Mozilla/5.0 (Windows NT 10.0) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/130.0 Safari/537.36 Edg/130.0')).toBe('Microsoft')
    expect(speechProvider('Mozilla/5.0 (X11; Linux) Gecko/20100101 Firefox/130.0')).toBeNull()
  })
})
