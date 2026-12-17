import { mountSuspended } from '@nuxt/test-utils/runtime'
import { flushPromises } from '@vue/test-utils'
import { beforeAll, beforeEach, describe, expect, it, vi } from 'vitest'
import { ref } from 'vue'
import AdoptDialog from '~/components/idea/AdoptDialog.vue'

const mutate = vi.hoisted(() => vi.fn())

vi.mock('@vue/apollo-composable', async (original) => {
  const actual = await original<typeof import('@vue/apollo-composable')>()

  return {
    ...actual,
    useQuery: () => ({
      loading: ref(false),
      result: ref({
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
