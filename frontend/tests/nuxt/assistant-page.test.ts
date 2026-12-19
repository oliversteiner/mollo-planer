import { mountSuspended, mockNuxtImport } from '@nuxt/test-utils/runtime'
import { flushPromises } from '@vue/test-utils'
import { beforeAll, beforeEach, describe, expect, it, vi } from 'vitest'
import { ref } from 'vue'
import AssistantPage from '~/pages/assistant.vue'

const { draftCalls, importCalls, answer, idea, address } = vi.hoisted(() => ({
  address: { path: '/assistant', fullPath: '/assistant', name: 'assistant', hash: '', params: {}, meta: {}, matched: [], redirectedFrom: undefined, query: {} as Record<string, string | undefined> },
  draftCalls: [] as Array<Record<string, unknown>>,
  importCalls: [] as Array<Record<string, unknown>>,
  answer: { projectId: null as string | null },
  idea: { draft: null as string | null }
}))

vi.mock('@vue/apollo-composable', async (original) => {
  const actual = await original<typeof import('@vue/apollo-composable')>()

  return {
    ...actual,
    useQuery: () => ({
      result: ref({ projects: [7, 9].map(id => ({ id: String(id), name: `Projekt ${id}`, viewerRights: ['PLANER_IMPORT'], archivedAt: null })) }),
      error: ref(null)
    }),
    useApolloClient: () => ({
      resolveClient: () => ({
        query: vi.fn(async () => ({ data: { idea: { id: '5', draft: idea.draft, project: { id: '7' } } } }))
      })
    }),
    useMutation: (document: unknown) => {
      const operation = (document as { definitions?: Array<{ name?: { value: string } }> }).definitions?.[0]?.name?.value

      return {
        mutate: operation === 'DraftPlan'
          ? vi.fn(async (variables: Record<string, unknown>) => {
              draftCalls.push(variables)

              return {
                data: {
                  draftPlan: { reply: 'Entwurf bereit.', plan: null, projectId: answer.projectId, templateId: null, hints: [], newLabels: [], choices: [], preview: null }
                }
              }
            })
          : operation === 'ImportPlan'
            ? vi.fn(async (variables: Record<string, unknown>) => {
                importCalls.push(variables)

                return { data: { importPlan: { ok: true, dryRun: true, projectId: '7', changes: [{ kind: 'CREATE', path: 'milestones[0]', id: 'm-new-1', fields: [], title: 'Apéro' }], errors: [], warnings: [] } } }
              })
            : vi.fn(),
        loading: ref(false)
      }
    }
  }
})

vi.mock('~/components/rich-text/Editor.vue', () => ({
  default: { template: '<div data-rich-text-editor />' }
}))

mockNuxtImport('useViewer', () => () => ({ viewer: ref({ id: '42' }) }))
mockNuxtImport('useRoute', () => () => address)

beforeAll(async () => {
  await useNuxtApp().$i18n.setLocale('de')
})

beforeEach(() => {
  draftCalls.length = 0
  importCalls.length = 0
  answer.projectId = null
  idea.draft = null
  address.query = {}
  vi.spyOn(useRouter(), 'replace').mockImplementation(async (to) => {
    const query = (to as { query?: Record<string, string | undefined> }).query

    if (!query) {
      return undefined
    }

    address.query = Object.fromEntries(Object.entries(query).filter(([, value]) => value !== undefined))
  })
  sessionStorage.removeItem('assistant-draft-v2:42')
})

describe('assistant page target kind', () => {
  it('sends null targetKind when automatic mode is selected', async () => {
    const page = await mountSuspended(AssistantPage)
    const textarea = page.find('wa-textarea').element as unknown as { value: string }
    textarea.value = 'Bitte planen'
    page.find('wa-textarea').element.dispatchEvent(new Event('input'))
    await page.find('.chat-input form').trigger('submit')
    await flushPromises()

    expect(draftCalls[0]).toMatchObject({ targetKind: null })
    page.unmount()
  })

  it.each(['MILESTONE', 'TODO', 'TASK'] as const)('sends the selected %s target kind with the GraphQL mutation', async (kind) => {
    const page = await mountSuspended(AssistantPage)
    const select = page.find('[data-testid="assistant-target"]').element as unknown as { value: string }
    select.value = kind
    page.find('[data-testid="assistant-target"]').element.dispatchEvent(new Event('change'))

    const textarea = page.find('wa-textarea').element as unknown as { value: string }
    textarea.value = 'Bitte planen'
    page.find('wa-textarea').element.dispatchEvent(new Event('input'))
    await page.find('.chat-input form').trigger('submit')
    await flushPromises()

    expect(draftCalls).toHaveLength(1)
    expect(draftCalls[0]).toMatchObject({ targetKind: kind })
    page.unmount()
  })

  it('restores an explicit target kind from the current user session', async () => {
    sessionStorage.setItem('assistant-draft-v2:42', JSON.stringify({
      messages: [{ role: 'USER', content: 'Vorhandener Chat' }],
      targetKind: 'TASK'
    }))

    const page = await mountSuspended(AssistantPage)
    const select = page.find('[data-testid="assistant-target"]').element as unknown as { value: string, disabled: boolean }

    expect(select.value).toBe('TASK')
    expect(select.disabled).toBe(true)
    page.unmount()
  })

  it('restores older chats without a target kind in automatic mode', async () => {
    sessionStorage.setItem('assistant-draft-v2:42', JSON.stringify({
      messages: [{ role: 'USER', content: 'Alter Chat' }]
    }))

    const page = await mountSuspended(AssistantPage)
    const select = page.find('[data-testid="assistant-target"]').element as unknown as { value: string, disabled: boolean }

    expect(select.value).toBe('')
    expect(select.disabled).toBe(true)
    page.unmount()
  })
})

/** The page opened from a project or an idea (the address carries it). */
function open(key: string, value: string) {
  address.query = { [key]: value }

  return mountSuspended(AssistantPage)
}

async function type(page: Awaited<ReturnType<typeof mountSuspended>>, text: string) {
  const textarea = page.find('wa-textarea').element as unknown as { value: string }
  textarea.value = text
  page.find('wa-textarea').element.dispatchEvent(new Event('input'))
  await page.find('.chat-input form').trigger('submit')
  await flushPromises()
}

function projectSelect(page: Awaited<ReturnType<typeof mountSuspended>>) {
  return page.find('[data-testid="assistant-project"]').element as unknown as { value: string, disabled: boolean }
}

describe('assistant page project (Auftrag 121 B)', () => {
  it('takes the project of the entry, then leaves the address so a reload keeps the chat (A-15)', async () => {
    const page = await open('project', '7')
    await flushPromises()

    expect(address.query.project).toBeUndefined()
    expect(projectSelect(page).value).toBe('7')

    await type(page, 'Ein ToDo')
    expect(draftCalls[0]).toMatchObject({ projectId: '7' })
    page.unmount()

    const reloaded = await mountSuspended(AssistantPage)
    await flushPromises()

    expect(reloaded.text()).toContain('Ein ToDo')
    expect(projectSelect(reloaded).value).toBe('7')
    reloaded.unmount()
  })

  it('keeps the project of the entry on a reload before the first message (Auftrag 121 C9)', async () => {
    sessionStorage.setItem('assistant-draft-v2:42', JSON.stringify({ messages: [], projectId: '7', targetKind: 'TASK' }))
    const original = performance.getEntriesByType.bind(performance)
    vi.spyOn(performance, 'getEntriesByType').mockImplementation(type => type === 'navigation' ? [{ type: 'reload' } as unknown as PerformanceEntry] : original(type))

    const page = await mountSuspended(AssistantPage)
    await flushPromises()

    expect(projectSelect(page).value).toBe('7')
    expect((page.find('[data-testid="assistant-target"]').element as unknown as { value: string }).value).toBe('TASK')
    vi.restoreAllMocks()
    page.unmount()
  })

  it('starts on "Automatisch" from the menu when no chat is kept', async () => {
    sessionStorage.setItem('assistant-draft-v2:42', JSON.stringify({ messages: [], projectId: '7', targetKind: 'TASK' }))

    const page = await mountSuspended(AssistantPage)

    expect(projectSelect(page).value).toBe('')
    expect((page.find('[data-testid="assistant-target"]').element as unknown as { value: string }).value).toBe('')
    page.unmount()
  })

  it('takes the project the server found in the message and sends it on', async () => {
    answer.projectId = '9'
    const page = await mountSuspended(AssistantPage)

    await type(page, 'Etwas für das Sommerfest')
    expect(draftCalls[0]).toMatchObject({ projectId: null })
    expect(projectSelect(page).value).toBe('9')

    await type(page, 'Und noch etwas')
    expect(draftCalls[1]).toMatchObject({ projectId: '9' })
    page.unmount()
  })

  it('"Neu beginnen" puts project and target back on "Automatisch" (A-18)', async () => {
    sessionStorage.setItem('assistant-draft-v2:42', JSON.stringify({ messages: [{ role: 'USER', content: 'Alt' }], projectId: '7', targetKind: 'TASK' }))
    const page = await mountSuspended(AssistantPage)
    const reset = page.findAll('.chat-input wa-button').find(button => button.text().includes('Neu beginnen'))!

    await reset.trigger('click')

    expect(projectSelect(page).value).toBe('')
    expect(projectSelect(page).disabled).toBe(false)
    expect((page.find('[data-testid="assistant-target"]').element as unknown as { value: string }).value).toBe('')
    page.unmount()
  })

  it('shows the saved draft of an idea at once, checked, without asking Claude (C5a)', async () => {
    idea.draft = JSON.stringify({ format: 'planer-v2', excerpt: true, project: {}, milestones: [{ id: 'm-new-1', title: 'Apéro', todos: [] }] })
    const page = await open('idea', '5')
    await flushPromises()

    expect(draftCalls).toHaveLength(0)
    expect(importCalls[0]).toMatchObject({ projectId: '7', dryRun: true, ideaId: '5' })
    expect(page.text()).toContain('Der gespeicherte Entwurf der Idee steht in der Vorschau.')
    expect(page.text()).toContain('Apéro')

    await type(page, 'Noch ein Task dazu')
    expect(draftCalls[0]).toMatchObject({ ideaId: '5', projectId: '7' })
    expect((draftCalls[0]!.messages as Array<{ content: string }>).map(message => message.content)).toEqual(['Noch ein Task dazu'])
    page.unmount()
  })

  it('lets the assistant plan an idea without a draft', async () => {
    const page = await open('idea', '5')
    await flushPromises()

    expect(draftCalls[0]).toMatchObject({ ideaId: '5' })
    page.unmount()
  })
})
