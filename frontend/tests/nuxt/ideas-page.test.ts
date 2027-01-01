import { mountSuspended, mockNuxtImport } from '@nuxt/test-utils/runtime'
import { beforeAll, beforeEach, describe, expect, it, vi } from 'vitest'
import { ref } from 'vue'
import Ideas from '~/pages/ideas.vue'
import IdeaList from '~/components/idea/List.vue'

const queryVariables = vi.hoisted(() => [] as unknown[])
const data = vi.hoisted(() => ({ options: { projects: [] as { project: { id: string, name: string }, count: number }[], withoutProjectCount: 0 }, ideas: [] as Record<string, unknown>[], forMeAny: 0, total: null as number | null, secondPage: [] as Record<string, unknown>[], pageCalls: [] as unknown[] }))

const base = { updatedAt: '2026-11-18T10:00:00+00:00', visibleToProject: false, description: null, draft: null, createdAt: '2026-11-18T10:00:00+00:00', adoptedAt: null, archivedAt: null, implementedRef: null, implementedAt: null, viewerCanArchive: false, viewerCanUpdate: false, viewerCanAdopt: false, viewerCanDiscard: false, kind: null, discardReason: null, discardedAt: null, isDraftValid: null, draftProblems: [], project: null, addressedTo: null, adoptedBy: null, adoptedProject: null, discardedBy: null, todos: [] }
/** The variables of the list query (the one with `first`), not of the counts or other queries. */
const listVariables = () => (queryVariables as (() => Record<string, unknown>)[]).filter(entry => typeof entry === 'function' && 'first' in entry()).at(-1)!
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
          countAll: total(data.total ?? 5),
          countOpen: total(data.total ?? 3),
          countAdopted: total(data.total ?? 1),
          countDiscarded: total(1),
          countArchive: total(4),
          forMeOpen: total(2),
          forMeAny: total(data.forMeAny),
          ideaFilterOptions: data.options,
          projects: []
        })
      }
    },
    useApolloClient: () => ({
      resolveClient: () => ({
        query: async ({ variables }: { variables: { page: number } }) => {
          data.pageCalls.push(variables.page)

          return { data: { ideas: { data: data.secondPage } } }
        }
      })
    }),
    useMutation: () => ({ mutate: vi.fn(), loading: ref(false) })
  }
})

mockNuxtImport('useDelete', () => () => ({ remove: vi.fn() }))

const proposal = { ...base, id: '10', title: 'Archiv-Neubau', status: 'OPEN', kind: 'PROJECT', author: { id: '7', name: 'Ada', isAgent: true }, addressedTo: { id: '1', name: 'Ich' }, viewerCanAdopt: true, viewerCanDiscard: true, isDraftValid: true }

beforeAll(async () => {
  await useNuxtApp().$i18n.setLocale('de')
})

beforeEach(() => {
  data.options = { projects: [], withoutProjectCount: 0 }
  data.forMeAny = 0
  data.total = null
  data.secondPage = []
  data.pageCalls = []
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
    const variables = listVariables() as () => { status: string | null, forMe: boolean }

    expect(variables().status).toBe('OPEN')
    expect(variables().forMe).toBe(false)

    await page.findAll('wa-button').find(button => button.text().startsWith('Angenommen'))!.trigger('click')

    expect(variables().status).toBe('ADOPTED')
  })

  it('passes the chosen status to the numbers of the project filter (121 D1)', async () => {
    const page = await mountSuspended(Ideas)
    const options = () => (queryVariables as (() => Record<string, unknown>)[]).filter(entry => typeof entry === 'function' && 'forMe' in entry() && !('first' in entry()) && !('projectIds' in entry())).at(-1)!() as { status: string | null }

    expect(options().status).toBe('OPEN')

    await page.findAll('wa-button').find(button => button.text().startsWith('Verworfen'))!.trigger('click')

    expect(options().status).toBe('DISCARDED')
  })

  it('asks an optional reason in the card when an own idea is discarded (121 D8)', async () => {
    const page = await mountSuspended(Ideas)
    const card = page.findAll('wa-card')[0]!

    await card.findAll('wa-button').find(button => button.text() === 'Verwerfen')!.trigger('click')

    expect(card.find('[data-reason-field]').exists()).toBe(true)
    expect(card.text()).toContain('Abbrechen')
  })

  it('says which filter is empty and offers «Alle zeigen» (121 D4)', async () => {
    data.ideas = []
    const page = await mountSuspended(Ideas)

    expect(page.text()).toContain('Keine offenen Ideen')

    await page.findAll('wa-button').find(button => button.text() === 'Alle zeigen')!.trigger('click')

    expect((listVariables() as () => { status: string | null })().status).toBeNull()
  })

  it('shows the number of every filter as a pill, in the name for screen readers too', async () => {
    const page = await mountSuspended(Ideas)
    const open = page.findAll('wa-button').find(button => button.text().startsWith('Offen'))!

    expect(open.find('wa-badge').text()).toBe('3')
    expect(open.text()).toBe('Offen, 3')
  })

  it('asks for the archive only with its filter, which stands last and explains itself (Auftrag 110)', async () => {
    const page = await mountSuspended(Ideas)
    const pills = page.findAll('[role="group"] wa-button')

    expect(listVariables()()).toMatchObject({ status: 'OPEN', archived: false })
    expect(pills.at(-1)!.text()).toContain('Archiv')
    expect(pills.at(-1)!.text()).toContain('4')
    await pills.at(-1)!.trigger('click')
    expect(listVariables()()).toMatchObject({ status: null, forMe: false, archived: true })
    expect(page.text()).toContain('Angenommene Ideen kommen automatisch hierher.')
  })

  it('leads from the empty «Angenommen» to the archive', async () => {
    data.ideas = []
    const page = await mountSuspended(Ideas)

    await page.findAll('[role="group"] wa-button').find(button => button.text().includes('Angenommen'))!.trigger('click')
    await page.findAll('wa-button').find(button => button.text() === 'Archiv zeigen')!.trigger('click')
    expect(listVariables()()).toMatchObject({ archived: true })
  })

  it('offers archive, restore and «Als umgesetzt markieren» only to those who may, before Delete', async () => {
    const author = { id: '1', name: 'Ich', isAgent: false }
    data.ideas = [
      { ...base, id: '1', title: 'Offene', status: 'OPEN', viewerCanUpdate: true, viewerCanArchive: true, viewerCanMarkImplemented: true, author },
      { ...base, id: '2', title: 'Erledigte', status: 'ADOPTED', archivedAt: '2026-12-14T10:00:00+00:00', viewerCanArchive: true, author },
      { ...base, id: '3', title: 'Fremde', status: 'OPEN', author }
    ]
    const page = await mountSuspended(Ideas)
    const menu = (id: string) => page.find(`#idea-${id}`).findAll('wa-dropdown-item').map(item => item.text())

    expect(menu('1')).toEqual(['Als umgesetzt markieren', 'Archivieren', 'Löschen'])
    expect(menu('2')).toEqual([])
    expect(page.find('#idea-2').findAll('wa-button').map(button => button.text())).toEqual(['Wiederherstellen'])
    expect(menu('3')).toEqual([])
    expect(page.find('#idea-1 [data-help="ideas.archive"]').exists()).toBe(true)

    // The recipient of a proposal may change it, but only its author deletes it.
    data.ideas = [{ ...proposal, viewerCanUpdate: true, viewerCanArchive: true, viewerCanMarkImplemented: true }]
    const forMe = await mountSuspended(Ideas)
    expect(forMe.findAll('wa-dropdown-item').map(item => item.text())).toEqual(['Als umgesetzt markieren', 'Archivieren'])

    // While it is open, its author archives and deletes it, but does not mark it as implemented.
    data.ideas = [{ ...proposal, author, viewerCanAdopt: false, viewerCanUpdate: true, viewerCanArchive: true, viewerCanMarkImplemented: false }]
    const byMe = await mountSuspended(Ideas)
    expect(byMe.findAll('wa-dropdown-item').map(item => item.text())).toEqual(['Archivieren', 'Löschen'])
  })

  it('says when and with what an adopted idea was implemented', async () => {
    const author = { id: '1', name: 'Ich', isAgent: false }
    const done = { ...base, status: 'ADOPTED', adoptedAt: '2026-12-14T10:00:00+00:00', author }
    data.ideas = [
      { ...done, id: '1', title: 'Mit ToDo', todos: [{ id: '1107', title: 'Archiv', project: { id: '9' } }] },
      { ...done, id: '2', title: 'Mit Verweis', implementedRef: 'Auftrag 90', implementedAt: '2026-12-15' },
      { ...done, id: '3', title: 'Mit Adresse', implementedRef: 'https://example.org/pull/7' },
      { ...done, id: '4', title: 'Mit Skript', implementedRef: 'javascript:alert(1)' },
      { ...done, id: '5', title: 'Mit beidem', implementedRef: 'PR 7', todos: [{ id: '8', title: 'Eins', project: { id: '9' } }, { id: '9', title: 'Zwei', project: { id: '9' } }] }
    ]
    const page = await mountSuspended(Ideas)
    const line = (id: string) => page.find(`#idea-${id} .idea-implemented`)

    expect(line('1').text()).toBe('Umgesetzt am 14.12.2026 in ToDo t-1107 Archiv')
    expect(line('1').find('a').attributes('href')).toBe('/projects/9?todo=1107&focus=1')
    expect(line('2').text()).toBe('Umgesetzt am 15.12.2026 mit Auftrag 90')
    expect(line('3').find('a').attributes('href')).toBe('https://example.org/pull/7')
    expect(line('4').find('a').exists()).toBe(false)
    expect(line('5').text()).toBe('Umgesetzt am 14.12.2026 in den ToDos t-8 Eins, t-9 Zwei · PR 7')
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
    const variables = listVariables() as () => { status: string | null, forMe: boolean }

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

  describe('project filter (Auftrag 90)', () => {
    const options = (count: number) => Array.from({ length: count }, (_, index) => ({ project: { id: String(index + 1), name: `Projekt ${index + 1}` }, count: index + 1 }))

    it('shows no filter when there is no project with ideas', async () => {
      const page = await mountSuspended(Ideas)

      expect(page.find('.ideas-projects').exists()).toBe(false)
    })

    it('offers checkboxes below eight projects, with «Ohne Projekt»', async () => {
      data.options = { projects: options(7), withoutProjectCount: 2 }
      const page = await mountSuspended(Ideas)

      expect(page.findAll('.ideas-projects wa-checkbox')).toHaveLength(8)
      expect(page.find('.ideas-projects wa-select').exists()).toBe(false)
      expect(page.find('.ideas-projects').text()).toContain('Projekt 3 (3)')
      expect(page.find('.ideas-projects').text()).toContain('Ohne Projekt (2)')
    })

    it('offers a dropdown with several choices from eight projects on', async () => {
      data.options = { projects: options(8), withoutProjectCount: 0 }
      const page = await mountSuspended(Ideas)

      expect(page.find('.ideas-projects wa-select').exists()).toBe(true)
      expect(page.find('.ideas-projects wa-checkbox').exists()).toBe(false)
    })

    it('passes the chosen projects to the list and keeps them in the address', async () => {
      data.options = { projects: options(3), withoutProjectCount: 1 }
      const page = await mountSuspended(Ideas)
      const variables = listVariables() as () => { projectIds: string[] | null, withoutProject: boolean | null }

      expect(variables().projectIds).toBeNull()

      const boxes = page.findAll('.ideas-projects wa-checkbox')
      Object.defineProperty(boxes[1]!.element, 'checked', { value: true, configurable: true })
      await boxes[1]!.trigger('change')
      Object.defineProperty(boxes[3]!.element, 'checked', { value: true, configurable: true })
      await boxes[3]!.trigger('change')

      await vi.waitFor(() => expect(useRoute().query.projects).toBe('2'))
      expect(variables().projectIds).toEqual(['2'])
      expect(variables().withoutProject).toBe(true)
      expect(useRoute().query.none).toBe('1')
    })

    it('has no filter in a project and asks for that project only', async () => {
      data.options = { projects: options(3), withoutProjectCount: 1 }
      const page = await mountSuspended(IdeaList, { props: { projectId: '4' } })
      const variables = listVariables() as () => { projectIds: string[] | null }

      expect(page.find('.ideas-projects').exists()).toBe(false)
      expect(variables().projectIds).toEqual(['4'])
    })
  })

  it('«Für mich» offers «Weitere laden» by the number of all proposals, not only the open ones (k-3080)', async () => {
    useState('viewer').value = { id: '1', name: 'Ich', openProposalsForMe: 2 }
    data.forMeAny = 12
    data.ideas = Array.from({ length: 10 }, (_, index) => ({ ...proposal, id: String(index + 1), title: `Vorschlag ${index + 1}`, status: index < 8 ? 'ADOPTED' : 'OPEN' }))
    const page = await mountSuspended(Ideas)

    expect(page.find('[data-load-more]').exists()).toBe(true)
    expect(page.text()).toContain('10 von 12')
  })

  describe('loading more', () => {
    const idea = (id: string) => ({ ...base, id, title: `Idee ${id}`, status: 'OPEN', author: { id: '1', name: 'Ich', isAgent: false } })
    const loadMore = (page: Awaited<ReturnType<typeof mountSuspended>>) => page.find('[data-load-more]')

    it('offers «Weitere laden» with the count when there are more ideas than shown', async () => {
      data.ideas = Array.from({ length: 10 }, (_, index) => idea(String(index + 1)))
      data.total = 23
      const page = await mountSuspended(Ideas)

      expect(loadMore(page).exists()).toBe(true)
      expect(loadMore(page).text()).toContain('Weitere laden')
      expect(page.text()).toContain('10 von 23')
    })

    it('appends the second page without doubles and drops the button at the end', async () => {
      data.ideas = Array.from({ length: 10 }, (_, index) => idea(String(index + 1)))
      // the list moved by one entry meanwhile: id 10 is on both pages
      data.secondPage = [idea('10'), ...Array.from({ length: 12 }, (_, index) => idea(String(index + 11)))]
      data.total = 22
      const page = await mountSuspended(Ideas)

      await loadMore(page).trigger('click')
      await vi.waitFor(() => expect(page.findAll('wa-card')).toHaveLength(22))

      expect(data.pageCalls).toEqual([2])
      expect(page.text()).toContain('Idee 22')
      expect(loadMore(page).exists()).toBe(false)
    })

    it('has no button when everything is shown', async () => {
      data.total = 2
      const page = await mountSuspended(Ideas)

      expect(loadMore(page).exists()).toBe(false)
    })

    it('starts again at the first page when the filter changes', async () => {
      data.ideas = Array.from({ length: 10 }, (_, index) => idea(String(index + 1)))
      data.secondPage = [idea('11')]
      data.total = 11
      const page = await mountSuspended(Ideas)

      await loadMore(page).trigger('click')
      await vi.waitFor(() => expect(page.findAll('wa-card')).toHaveLength(11))
      await page.findAll('wa-button').find(button => button.text().startsWith('Angenommen'))!.trigger('click')

      expect(page.findAll('wa-card')).toHaveLength(10)
    })
  })
})
