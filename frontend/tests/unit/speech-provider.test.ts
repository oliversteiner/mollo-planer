import { describe, expect, it } from 'vitest'
import { speechProvider } from '../../app/composables/useSpeechInput'

describe('speechProvider (Auftrag 121 A-19)', () => {
  it('names who recognizes the speech in the browser', () => {
    expect(speechProvider('Mozilla/5.0 (Macintosh) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.0 Safari/605.1.15')).toBe('Apple')
    expect(speechProvider('Mozilla/5.0 (Macintosh) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/130.0 Safari/537.36')).toBe('Google')
    expect(speechProvider('Mozilla/5.0 (Windows NT 10.0) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/130.0 Safari/537.36 Edg/130.0')).toBe('Microsoft')
    expect(speechProvider('Mozilla/5.0 (X11; Linux) Gecko/20100101 Firefox/130.0')).toBeNull()
  })

  it('says Apple for every browser on iPhone and iPad, also an iPad in desktop mode (H2)', () => {
    expect(speechProvider('Mozilla/5.0 (iPhone; CPU iPhone OS 18_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) CriOS/130.0 Mobile/15E148 Safari/604.1')).toBe('Apple')
    expect(speechProvider('Mozilla/5.0 (iPad; CPU OS 18_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) EdgiOS/130.0 Mobile/15E148 Safari/605.1.15')).toBe('Apple')
    expect(speechProvider('Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.0 Safari/605.1.15', 5)).toBe('Apple')
    expect(speechProvider('Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/130.0 Safari/537.36', 0)).toBe('Google')
  })
})
