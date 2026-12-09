import { mockNuxtImport, mountSuspended } from '@nuxt/test-utils/runtime'
import { beforeAll, beforeEach, describe, expect, it, vi } from 'vitest'
import AgentProjectList from '~/components/agent/ProjectList.vue'
import AgentProjectsSection from '~/components/agent/ProjectsSection.vue'
import { installElementInternals } from './support/element-internals'

/**
 * The projects of an agent as tick boxes (Auftrag 78, docs/ux-agenten.md 7.3): saved only with «Projekte speichern»,
 * a summary says what changes first, a refused change keeps its row with the reason, a filter appears from 7 projects.
 */
const { setProjects } = vi.hoisted(() => ({ setProjects: vi.fn() }))

vi.mock('@vue/apollo-composable', () => ({
  useQuery: () => ({ result: { value: undefined }, loading: { value: false }, refetch: vi.fn() }),
  useMutation: () => ({ mutate: setProjects })
}))
mockNuxtImport('useViewer', () => () => ({ can: () => true }))

installElementInternals()

const agent = { id: '3', name: 'Bob', projects: [{ id: '1', name: 'Alpha' }, { id: '9', name: 'Fremd' }] }
const projects = [{ id: '1', name: 'Alpha' }, { id: '2', name: 'Beta' }, { id: '3', name: 'Gamma' }]

beforeAll(async () => {
  await useNuxtApp().$i18n.setLocale('de')
})

beforeEach(() => {
  setProjects.mockReset().mockResolvedValue({ data: { setAgentProjects: { results: [{ projectId: '2', action: 'ADD', ok: true, code: null, message: null }] } } })
})

const mount = () => mountSuspended(AgentProjectsSection, { props: { agent: agent as never, projects } })
const tick = async (section: Awaited<ReturnType<typeof mount>>, name: string) => {
  const box = section.findAll('wa-checkbox').find(entry => entry.text() === name)!

  Object.defineProperty(box.element, 'checked', { value: !(box.element as unknown as { checked: boolean }).checked, configurable: true })
  await box.trigger('change')
}

describe('agent page: section «Projekte»', () => {
  it('ticks the projects of the agent the person may manage and not those she may not', async () => {
    const section = await mount()
    const names = section.findAll('wa-checkbox').map(box => [box.text(), (box.element as unknown as { checked: boolean }).checked])

    expect(names).toEqual([['Alpha', true], ['Beta', false], ['Gamma', false]])
    expect(section.text()).not.toContain('Fremd')
    expect(section.text()).toContain('Aufgeführt sind nur Projekte, in denen du Mitglieder verwalten darfst.')
  })

  it('shows no filter field below 7 projects', async () => {
    const section = await mount()

    expect(section.find('wa-input[type="search"]').exists()).toBe(false)
  })

  it('has a filter field from 7 projects that hides rows', async () => {
    const many = Array.from({ length: 7 }, (_, index) => ({ id: String(index + 20), name: `Projekt ${index + 1}` }))
    const list = await mountSuspended(AgentProjectList, { props: { projects: many, modelValue: [], label: 'Projekte' } })

    expect(list.find('wa-input').exists()).toBe(true)
    ;(list.vm as unknown as { query: string }).query = 'Projekt 3'
    await vi.waitFor(() => expect(list.findAll('wa-checkbox')).toHaveLength(1))
  })

  it('keeps «Projekte speichern» off until something changes, and sends nothing before', async () => {
    const section = await mount()
    const save = section.findAll('wa-button').find(button => button.text() === 'Projekte speichern')!

    expect((save.element as unknown as { disabled: boolean }).disabled).toBe(true)
    expect(setProjects).not.toHaveBeenCalled()
  })

  it('says what is added and what is removed, with the note that tasks stay, and saves both with one click', async () => {
    const section = await mount()

    await tick(section, 'Beta')
    await tick(section, 'Alpha')

    const summary = section.find('.projects-summary').text()

    expect(summary).toContain('Hinzu: Beta.')
    expect(summary).toContain('Entfernt: Alpha. Tasks und Kommentare bleiben bei Bob.')

    await section.findAll('wa-button').find(button => button.text() === 'Projekte speichern')!.trigger('click')

    await vi.waitFor(() => expect(setProjects).toHaveBeenCalledWith({ agentId: '3', add: ['2'], remove: ['1'] }))
  })

  it('shows the reason in exactly the row that was refused and keeps its wish', async () => {
    setProjects.mockResolvedValue({ data: { setAgentProjects: { results: [
      { projectId: '2', action: 'ADD', ok: false, code: 'NOT_ALLOWED', message: 'Dir fehlt das Recht.' },
      { projectId: '3', action: 'ADD', ok: true, code: null, message: null }
    ] } } })
    const section = await mount()

    await tick(section, 'Beta')
    await tick(section, 'Gamma')
    await section.findAll('wa-button').find(button => button.text() === 'Projekte speichern')!.trigger('click')

    await vi.waitFor(() => expect(section.find('.agent-project-error').exists()).toBe(true))
    expect(section.findAll('.agent-project-error')).toHaveLength(1)
    expect(section.find('.agent-project-error').text()).toBe('Nicht gespeichert: Dir fehlt das Recht.')
    expect((section.findAll('wa-checkbox').find(box => box.text() === 'Beta')!.element as unknown as { checked: boolean }).checked).toBe(true)
  })

  it('tells the page when something is unsaved, and when it is not', async () => {
    const section = await mount()

    expect(section.emitted('dirty')?.at(-1)).toEqual([false])
    await tick(section, 'Beta')
    expect(section.emitted('dirty')?.at(-1)).toEqual([true])
  })
})
