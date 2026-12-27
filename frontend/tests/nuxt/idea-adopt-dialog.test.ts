import { mountSuspended } from '@nuxt/test-utils/runtime'
import { flushPromises } from '@vue/test-utils'
import { beforeAll, beforeEach, describe, expect, it, vi } from 'vitest'
import { ref } from 'vue'
import AdoptDialog from '~/components/idea/AdoptDialog.vue'

const mutate = vi.hoisted(() => vi.fn())
const templates = vi.hoisted(() => ({ list: [] as unknown[] }))

vi.mock('@vue/apollo-composable', async (original) => {
  const actual = await original<typeof import('@vue/apollo-composable')>()

  return {
    ...actual,
    useQuery: () => ({
      loading: ref(false),
      result: ref({
        templates: templates.list,
        projects: [
          { id: '5', name: 'Mollo Marketing', viewerRights: ['PLANER_IMPORT'], archivedAt: null },
          { id: '6', name: 'Nur lesen', viewerRights: [], archivedAt: null },
          { id: '7', name: 'Archiviert', viewerRights: ['PLANER_IMPORT'], archivedAt: '2026-11-01T00:00:00+00:00' }
        ]
      })
    }),
    useMutation: () => ({ mutate, loading: ref(false) })
  }
})

const idea = { id: '10', title: 'Marketing-Plan', kind: 'PROJECT' as const, draft: null, project: null, author: { name: 'Ada', isAgent: true } }

beforeAll(async () => {
  await useNuxtApp().$i18n.setLocale('de')
})

beforeEach(() => {
  templates.list = []
  mutate.mockReset()
  mutate.mockResolvedValue({ data: { adoptIdea: { ok: true, dryRun: true, projectId: null, changes: [], errors: [], warnings: [] } } })
})

describe('AdoptDialog (Auftrag 121 I-1)', () => {
  it('offers a new project or a project where the person may import, and adopts into the chosen one', async () => {
    const wrapper = await mountSuspended(AdoptDialog, { props: { idea, open: true } })
    await flushPromises()

    const select = wrapper.find('[data-testid="adopt-target"]')
    expect(select.exists()).toBe(true)
    const options = select.findAll('wa-option').map(option => option.text().trim())
    expect(options).toEqual(['Neues Projekt', 'Mollo Marketing'])
    expect(mutate).toHaveBeenLastCalledWith(expect.objectContaining({ projectId: null, dryRun: true }))
    expect(wrapper.find('wa-input').exists()).toBe(true)

    select.element.setAttribute('value', '5')
    ;(select.element as HTMLSelectElement).value = '5'
    await select.trigger('change')
    await flushPromises()

    expect(mutate).toHaveBeenLastCalledWith(expect.objectContaining({ projectId: '5', projectName: null, dryRun: true }))
    expect(wrapper.find('wa-input').exists()).toBe(false)
    expect(wrapper.text()).toContain('Der Vorschlag ergänzt das Projekt Mollo Marketing.')

    mutate.mockResolvedValue({ data: { adoptIdea: { ok: true, dryRun: false, projectId: '5', changes: [], errors: [], warnings: [] } } })
    const confirm = wrapper.findAll('wa-button').find(button => button.text() === 'Übernehmen')!
    await confirm.trigger('click')
    await flushPromises()

    expect(mutate).toHaveBeenLastCalledWith(expect.objectContaining({ projectId: '5', projectName: null, dryRun: false }))
    expect(wrapper.emitted('adopted')?.[0]).toEqual([{ projectId: '5', name: 'Mollo Marketing', created: false }])
  })
})

describe('AdoptDialog, labels of a new project (Auftrag 147)', () => {
  const software = { id: '3', name: 'Softwareprojekt', labels: [{ key: 'bug', name: 'Fehler', names: [{ locale: 'DE', name: 'Fehler' }], category: null, color: 'red' }] }
  const draft = (labels?: unknown[]) => JSON.stringify({
    format: 'planer-v2',
    revision: 0,
    project: { name: 'Archiv', locale: 'de', members: [], ...(labels ? { labels } : {}) },
    milestones: [{ id: 'm-new-1', title: 'Start', todos: [{ id: 't-new-1', title: 'Arbeit', tasks: [{ id: 'k-new-1', title: 'Erste Aufgabe', status: 'open', labels: ['bug'] }] }] }]
  })
  const mountWith = async (text: string, kind: 'PROJECT' | 'PLAN' = 'PROJECT') => {
    const wrapper = await mountSuspended(AdoptDialog, { props: { idea: { ...idea, kind, draft: text }, open: true } })
    await flushPromises()

    return wrapper
  }

  async function choose(wrapper: Awaited<ReturnType<typeof mountWith>>, testId: string, value: string) {
    const select = wrapper.find(`[data-testid="${testId}"]`)
    ;(select.element as HTMLSelectElement).value = value
    await select.trigger('change')
    await flushPromises()
  }

  it('offers the templates when the draft has no labels, checks again and adopts with the chosen one', async () => {
    templates.list = [software]
    const wrapper = await mountWith(draft())
    const select = wrapper.find('[data-testid="adopt-labels"]')

    expect(select.attributes('data-help')).toBe('idea.adoptLabels')
    expect(select.findAll('wa-option').map(option => option.text().trim())).toEqual(['Aus dem Entwurf', 'Softwareprojekt'])
    expect(mutate).toHaveBeenLastCalledWith(expect.objectContaining({ templateId: null, dryRun: true }))

    await choose(wrapper, 'adopt-labels', '3')
    expect(mutate).toHaveBeenLastCalledWith(expect.objectContaining({ templateId: '3', dryRun: true }))
    // The preview names the label of the task as the new project will.
    expect(wrapper.find('.adopt-preview').text()).toContain('Fehler')

    await wrapper.findAll('wa-button').find(button => button.text() === 'Projekt anlegen')!.trigger('click')
    await flushPromises()
    expect(mutate).toHaveBeenLastCalledWith(expect.objectContaining({ templateId: '3', dryRun: false }))
  })

  it('shows how many labels the draft has instead of the choice', async () => {
    templates.list = [software]
    const wrapper = await mountWith(draft([{ key: 'bug', color: 'red' }, { key: 'feature', color: 'blue' }]))

    expect(wrapper.find('[data-testid="adopt-labels"]').exists()).toBe(false)
    expect(wrapper.text()).toContain('Labels aus dem Entwurf (2)')
  })

  it('shows nothing about labels without templates', async () => {
    const wrapper = await mountWith(draft())

    expect(wrapper.find('[data-testid="adopt-labels"]').exists()).toBe(false)
    expect(wrapper.text()).not.toContain('Labels aus dem Entwurf')
  })

  it('sends no template when the proposal goes into an existing project', async () => {
    templates.list = [software]
    const wrapper = await mountWith(draft())

    await choose(wrapper, 'adopt-labels', '3')
    await choose(wrapper, 'adopt-target', '5')

    expect(wrapper.find('[data-testid="adopt-labels"]').exists()).toBe(false)
    expect(mutate).toHaveBeenLastCalledWith(expect.objectContaining({ projectId: '5', templateId: null }))
  })

  it('keeps the answer to the latest choice when an earlier check comes back later', async () => {
    templates.list = [software]
    const wrapper = await mountWith(draft())
    const answer = (ok: boolean) => ({ data: { adoptIdea: { ok, dryRun: true, projectId: null, changes: [], errors: ok ? [] : [{ path: '', kind: 'x', message: 'Zu spät' }], warnings: [] } } })
    let late: (value: unknown) => void = () => {}

    mutate.mockReturnValueOnce(new Promise((resolve) => {
      late = resolve
    })).mockResolvedValueOnce(answer(true))
    await choose(wrapper, 'adopt-labels', '3')
    await choose(wrapper, 'adopt-labels', 'draft')
    late(answer(false))
    await flushPromises()

    expect(wrapper.text()).not.toContain('Zu spät')
  })
})
