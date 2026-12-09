import { mountSuspended, mockNuxtImport } from '@nuxt/test-utils/runtime'
import { beforeAll, beforeEach, describe, expect, it, vi } from 'vitest'
import { ref } from 'vue'
import Ideas from '~/pages/ideas.vue'

const queryVariables = vi.hoisted(() => [] as unknown[])
const data = vi.hoisted(() => ({ ideas: [] as Record<string, unknown>[], forMeAny: 0 }))

const base = { description: null, draft: null, createdAt: '2026-11-18T10:00:00+00:00', adoptedAt: null, viewerCanUpdate: false, viewerCanAdopt: false, viewerCanDiscard: false, kind: null, discardReason: null, discardedAt: null, isDraftValid: null, draftProblems: [], project: null, addressedTo: null, adoptedBy: null, adoptedProject: null, discardedBy: null, todos: [] }
const total = (value: number) => ({ paginatorInfo: { total: value } })

vi.mock('@vue/apollo-composable', async (original) => {
  const actual = await original<typeof import('@vue/apollo-composable')>()

  return {
    ...actual,
    useQuery: (_query: unknown, variables: () => unknown) => {
      if (typeof variables === 'function') {
        queryVariables.push(variables)
      }

      return {
        loading: ref(false),
        result: ref({
          ideas: { data: data.ideas },
          countAll: total(5),
          countOpen: total(3),
          countAdopted: total(1),
          countDiscarded: total(1),
          forMeOpen: total(2),
          forMeAny: total(data.forMeAny)
        })
      }
    },
    useMutation: () => ({ mutate: vi.fn(), loading: ref(false) })
  }
})

mockNuxtImport('useDelete', () => () => ({ remove: vi.fn() }))

const proposal = { ...base, id: '10', title: 'Archiv-Neubau', status: 'OPEN', kind: 'PROJECT', author: { id: '7', name: 'Ada', isAgent: true }, addressedTo: { id: '1', name: 'Ich' }, viewerCanAdopt: true, viewerCanDiscard: true, isDraftValid: true }

beforeAll(async () => {
  await useNuxtApp().$i18n.setLocale('de')
})

beforeEach(() => {
  data.forMeAny = 0
  data.ideas = [
    { ...base, id: '1', title: 'Podcast starten', status: 'OPEN', viewerCanUpdate: true, author: { id: '1', name: 'Ich', isAgent: false } },
    { ...base, id: '2', title: 'Fremde Idee', status: 'ADOPTED', author: { id: '2', name: 'Lindita', isAgent: false }, todos: [{ id: '5', title: 'Daraus', project: { id: '9' } }] }
  ]
  useState('viewer').value = { id: '1', name: 'Ich', openProposalsForMe: 0 }
})

describe('ideas page', () => {
  it('lists ideas, offers own ones the actions and links the todos of an adopted one', async () => {
    const page = await mountSuspended(Ideas)

    expect(page.text()).toContain('Podcast starten')
    expect(page.text()).toContain('Mit dem Assistenten planen')
    expect(page.text()).toContain('Daraus')
    // the foreign idea has no actions: one footer only
    expect(page.findAll('wa-card')).toHaveLength(2)
    expect(page.findAll('wa-card')[1]!.text()).not.toContain('Verwerfen')
  })

  it('filters by status: "Offen" is the start, the buttons switch', async () => {
    const page = await mountSuspended(Ideas)
    const variables = queryVariables.at(-1) as () => { status: string | null, forMe: boolean }

    expect(variables().status).toBe('OPEN')
    expect(variables().forMe).toBe(false)

    await page.findAll('wa-button').find(button => button.text().startsWith('Angenommen'))!.trigger('click')

    expect(variables().status).toBe('ADOPTED')
  })

  it('shows the number of every filter as a pill, in the name for screen readers too', async () => {
    const page = await mountSuspended(Ideas)
    const open = page.findAll('wa-button').find(button => button.text().startsWith('Offen'))!

    expect(open.find('wa-badge').text()).toBe('3')
    expect(open.text()).toBe('Offen, 3')
  })

  it('hides «Für mich» until the person was sent a proposal, then offers it with the number of open ones', async () => {
    const without = await mountSuspended(Ideas)

    expect(without.findAll('wa-button').some(button => button.text().startsWith('Für mich'))).toBe(false)

    data.forMeAny = 4
    const page = await mountSuspended(Ideas)
    const forMe = page.findAll('wa-button').find(button => button.text().startsWith('Für mich'))!

    expect(forMe.text()).toBe('Für mich, 2')
  })

  it('starts with «Für mich» when proposals wait', async () => {
    useState('viewer').value = { id: '1', name: 'Ich', openProposalsForMe: 2 }
    data.forMeAny = 2
    await mountSuspended(Ideas)
    const variables = queryVariables.at(-1) as () => { status: string | null, forMe: boolean }

    expect(variables().forMe).toBe(true)
    expect(variables().status).toBeNull()
  })

  it('shows an open proposal with its kind, author, agent mark and the three actions for the recipient', async () => {
    data.ideas = [proposal]
    const page = await mountSuspended(Ideas)
    const card = page.find('wa-card')

    expect(card.text()).toContain('Neues Projekt')
    expect(card.text()).toContain('Vorschlag von Ada')
    expect(card.text()).toContain('Agent')
    expect(card.text()).toContain('für dich')
    expect(card.text()).toContain('Als Projekt anlegen')
    expect(card.text()).toContain('Im Assistenten anpassen')
    expect(card.text()).toContain('Verwerfen')
    expect(card.text()).not.toContain('Bearbeiten')
    expect(card.text()).not.toContain('Löschen')
  })

  it('names the project of an addition and offers «In Projekt übernehmen»', async () => {
    data.ideas = [{ ...proposal, kind: 'PLAN', project: { id: '4', name: 'Club DB' } }]
    const card = (await mountSuspended(Ideas)).find('wa-card')

    expect(card.text()).toContain('Ergänzung zu Club DB')
    expect(card.text()).toContain('In Projekt übernehmen')
  })

  it('opens the reason field in the card (no dialog) and asks «Vorschlag verwerfen»', async () => {
    data.ideas = [proposal]
    const page = await mountSuspended(Ideas)

    await page.findAll('wa-button').find(button => button.text() === 'Verwerfen')!.trigger('click')

    expect(page.find('wa-textarea').exists()).toBe(true)
    const field = page.find('wa-textarea').element as HTMLElement & { hint?: string }

    expect(field.getAttribute('hint') ?? field.hint).toBe('Geht an den Agenten.')
    expect(page.findAll('wa-button').some(button => button.text() === 'Vorschlag verwerfen')).toBe(true)
  })

  it('shows an adopted proposal with a link to the project and no actions', async () => {
    data.ideas = [{ ...proposal, status: 'ADOPTED', viewerCanAdopt: false, adoptedProject: { id: '12', name: 'Archiv' }, adoptedBy: { id: '1', name: 'Ich' }, adoptedAt: '2026-11-19T10:00:00+00:00' }]
    const card = (await mountSuspended(Ideas)).find('wa-card')

    expect(card.text()).toContain('Angenommen')
    expect(card.find('a[href="/projects/12"]').exists()).toBe(true)
    expect(card.text()).not.toContain('Als Projekt anlegen')
  })

  it('shows a discarded proposal with its reason', async () => {
    data.ideas = [{ ...proposal, status: 'DISCARDED', viewerCanAdopt: false, discardReason: 'Passt nicht', discardedBy: { id: '1', name: 'Ich' }, discardedAt: '2026-11-19T10:00:00+00:00' }]
    const card = (await mountSuspended(Ideas)).find('wa-card')

    expect(card.text()).toContain('Verworfen')
    expect(card.text()).toContain('Grund: Passt nicht')
  })

  it('locks adopting while the draft is invalid and shows the messages', async () => {
    data.ideas = [{ ...proposal, isDraftValid: false, draftProblems: ['Lea ist kein Mitglied'] }]
    const page = await mountSuspended(Ideas)
    const card = page.find('wa-card')
    const adopt = card.findAll('wa-button').find(button => button.text() === 'Als Projekt anlegen')!

    expect(card.text()).toContain('Prüfen')
    expect(card.text()).toContain('Lea ist kein Mitglied')
    expect(adopt.element.hasAttribute('disabled') || (adopt.element as unknown as { disabled?: boolean }).disabled).toBe(true)
  })
})
