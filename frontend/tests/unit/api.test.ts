import { describe, expect, it } from 'vitest'
import { ACCOUNT_NOT_READY, classifyApiError, classifyApolloError, classifyRestError, isAbortError, pendingAccountPath, readCookie, readinessKind, safeRedirect, SETUP_REQUIRED, STRONG_AUTH_REQUIRED, withoutNulls } from '../../app/utils/api'

describe('readCookie', () => {
  it('returns the URL-decoded value, as Laravel expects it in X-XSRF-TOKEN', () => {
    expect(readCookie('locale=de; XSRF-TOKEN=eyJpdiI6%3D%3D; other=1', 'XSRF-TOKEN')).toBe('eyJpdiI6==')
  })

  it('keeps "=" inside the value and returns null for a missing cookie', () => {
    expect(readCookie('a=b=c', 'a')).toBe('b=c')
    expect(readCookie('a=b', 'XSRF-TOKEN')).toBeNull()
  })
})

describe('classifyApiError', () => {
  it('tells an unconfirmed mail from an account waiting for approval (ACCOUNT_NOT_READY)', () => {
    expect(classifyApiError(403, [{ extensions: { code: ACCOUNT_NOT_READY, reason: 'email' } }]).kind).toBe('unverified')
    expect(classifyApiError(403, [{ extensions: { code: ACCOUNT_NOT_READY, reason: 'approval' } }]).kind).toBe('awaiting-approval')
  })

  it('recognises the two codes of the strong-authentication lock (HTTP 403)', () => {
    expect(classifyApiError(403, [{ extensions: { code: SETUP_REQUIRED } }]).kind).toBe('setup-required')
    expect(classifyApiError(403, [{ extensions: { code: STRONG_AUTH_REQUIRED } }]).kind).toBe('reauth-required')
  })

  it('tells "not logged in" from "not allowed" (GraphQL answers with HTTP 200)', () => {
    expect(classifyApiError(null, [{ message: 'Unauthenticated.', extensions: { category: 'authentication' } }]).kind).toBe('unauthenticated')
    expect(classifyApiError(null, [{ message: 'This action is unauthorized.', extensions: { category: 'authorization' } }]).kind).toBe('unauthorized')
  })

  it('collects validation messages per field and keeps the backend message', () => {
    const error = classifyApiError(null, [{
      message: 'Validation failed for the field [createMilestone].',
      extensions: { category: 'validation', validation: { 'input.title': ['Das Feld Titel muss mindestens 2 Zeichen haben.'] } }
    }])

    expect(error.kind).toBe('validation')
    expect(error.fields).toEqual({ 'input.title': ['Das Feld Titel muss mindestens 2 Zeichen haben.'] })
    expect(error.message).toBe('Validation failed for the field [createMilestone].')
  })

  it('keeps a refusal with its sentence, its code and its details, and nothing else counts as one (Auftrag 39)', () => {
    const refusal = classifyApiError(200, [{ message: 'Dem Projekt fehlt der Kunde: Club DB.', extensions: { code: 'CUSTOMER_MISSING', refusal: true, projects: ['Club DB'] } }])

    expect(refusal).toEqual({ kind: 'refusal', message: 'Dem Projekt fehlt der Kunde: Club DB.', fields: {}, email: null, code: 'CUSTOMER_MISSING', details: { projects: ['Club DB'] } })
    expect(classifyApiError(200, [{ message: 'Internal server error', extensions: { code: 'X' } }]).kind).toBe('unknown')
  })

  it('treats 419 as an expired CSRF token and status 0 as a network failure', () => {
    expect(classifyApiError(419).kind).toBe('csrf')
    expect(classifyApiError(0).kind).toBe('network')
    expect(classifyApiError(500).kind).toBe('unknown')
  })
})

describe('classifyRestError', () => {
  it('reads Fortify validation errors and the lock code of account routes', () => {
    expect(classifyRestError(422, { message: 'Ungültig.', errors: { email: ['Diese Zugangsdaten sind ungültig.'] } }))
      .toEqual({ kind: 'validation', message: 'Ungültig.', fields: { email: ['Diese Zugangsdaten sind ungültig.'] }, email: null, code: null, details: {} })
    expect(classifyRestError(403, { message: 'Bitte melde dich erneut an.', code: STRONG_AUTH_REQUIRED }).kind).toBe('reauth-required')
  })

  it('copes with an empty or non-JSON body', () => {
    expect(classifyRestError(401, null).kind).toBe('unauthenticated')
    expect(classifyRestError(500, 'Server Error').kind).toBe('unknown')
  })
})

describe('classifyApolloError', () => {
  it('reads the lock from the body of an HTTP 403 network error', () => {
    const networkError = Object.assign(new Error('Response not successful'), {
      statusCode: 403,
      result: { errors: [{ message: 'Bitte richte zuerst einen zweiten Faktor ein.', extensions: { code: SETUP_REQUIRED } }] }
    })

    expect(classifyApolloError({ networkError }).kind).toBe('setup-required')
  })

  it('prefers GraphQL errors and treats a network error without status as offline', () => {
    expect(classifyApolloError({ graphQLErrors: [{ message: 'Unauthenticated.' }] }).kind).toBe('unauthenticated')
    expect(classifyApolloError({ networkError: new Error('Failed to fetch') }).kind).toBe('network')
  })

  it('accepts anything that was thrown, without a cast', () => {
    expect(classifyApolloError(null).kind).toBe('unknown')
    expect(classifyApolloError('boom').kind).toBe('unknown')
    expect(classifyApolloError(new Error('boom')).kind).toBe('unknown')
  })
})

describe('safeRedirect', () => {
  it('keeps paths inside the app', () => {
    expect(safeRedirect('/projects/1/kanban?task=2')).toBe('/projects/1/kanban?task=2')
  })

  it('refuses external or odd targets', () => {
    for (const target of ['https://evil.example', '//evil.example', '/\\evil.example', 'projects', undefined, ['/a']]) {
      expect(safeRedirect(target)).toBe('/')
    }
  })
})

describe('withoutNulls', () => {
  it('drops null filters so the backend applies no filter for them', () => {
    expect(withoutNulls({ projectId: '1', milestoneId: null, status: null })).toEqual({ projectId: '1' })
    expect(withoutNulls({ status: 'DONE' })).toEqual({ status: 'DONE' })
  })
})

describe('pendingAccountPath', () => {
  it('sends a locked account to the page that explains why', () => {
    expect(pendingAccountPath('unverified')).toBe('/account-pending?reason=email')
    expect(pendingAccountPath('awaiting-approval')).toBe('/account-pending?reason=approval')
  })

  it('returns null for every other state', () => {
    expect(pendingAccountPath(null)).toBeNull()
    expect(pendingAccountPath('setup-required')).toBeNull()
  })
})

describe('readinessKind', () => {
  it('lets only confirmed and approved accounts into the app', () => {
    expect(readinessKind({ approved: true, emailVerified: true })).toBeNull()
    expect(readinessKind({ approved: false, emailVerified: true })).toBe('awaiting-approval')
    expect(readinessKind({ approved: false, emailVerified: false })).toBe('unverified')
  })
})

describe('too many requests', () => {
  it('is its own kind, for REST and GraphQL, so the app can say "try again in a minute"', () => {
    expect(classifyRestError(429, { message: 'Too Many Attempts.' }).kind).toBe('throttled')
    expect(classifyApiError(429, []).kind).toBe('throttled')
  })
})

describe('isAbortError', () => {
  it('is true only for a request cancelled on purpose', () => {
    expect(isAbortError(new DOMException('The operation was aborted.', 'AbortError'))).toBe(true)
    expect(isAbortError(Object.assign(new Error('aborted'), { name: 'AbortError' }))).toBe(true)
  })

  it('is false for a network failure, a server error and nothing', () => {
    expect(isAbortError(new TypeError('Failed to fetch'))).toBe(false)
    expect(isAbortError({ statusCode: 500, name: 'ServerError' })).toBe(false)
    expect(isAbortError(null)).toBe(false)
    expect(isAbortError(undefined)).toBe(false)
  })
})
