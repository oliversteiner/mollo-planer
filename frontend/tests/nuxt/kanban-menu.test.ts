import { mockNuxtImport, mountSuspended } from '@nuxt/test-utils/runtime'
import { flushPromises } from '@vue/test-utils'
import { beforeAll, describe, expect, it, vi } from 'vitest'
import { computed, ref } from 'vue'
import type { ActionMenuItem } from '~/components/ActionMenu.vue'
import TaskCard from '~/components/task/Card.vue'
import KanbanPage from '~/pages/projects/[id]/kanban.vue'

/** The card menu offers "Löschen" where the backend allows it for this task (F5.3). */
function card(id: string, viewerCanDelete: boolean) {
  return {
    id,
    title: `Task ${id}`,
    icon: null,
    status: 'OPEN',
    boardPosition: Number(id),
    dueDate: null,
    commit: null,
    userStory: null,
    commentCount: 0,
    labels: [],
    assignee: null,
    todo: { id: '3', title: 'Programm' },
    viewerCanUpdate: true,
    viewerCanDelete
  }
}

type Card = ReturnType<typeof card>

const STATUSES = ['IDEA', 'PLANNED', 'OPEN', 'IN_PROGRESS', 'REVIEW', 'DONE']

/** One answer for every query of the page: the board, one milestone with one todo, no members. */
function board(tasks: Record<string, Card[]>) {
  const columns = STATUSES.map(status => ({ status, total: tasks[status]?.length ?? 0, scopeTotal: tasks[status]?.length ?? 0, tasks: tasks[status] ?? [], todoTotal: 0, todos: [] }))
  const total = columns.reduce((sum, column) => sum + column.total, 0)

  return {
    kanbanBoard: { milestoneCount: 1, total, scopeTotal: total, grouped: false, formerMembers: [], columns },
    project: { id: '1', members: [], milestones: [{ id: '7', title: 'Fest', release: null }] },
    todos: [{ id: '3', title: 'Programm', milestone: { id: '7', title: 'Fest' } }]
  }
}

const answer = ref(board({ OPEN: [card('1', true), card('2', false)] }))

vi.mock('@vue/apollo-composable', () => ({
  useQuery: () => ({ result: answer, loading: ref(false), error: ref(null), refetch: vi.fn() }),
  useMutation: () => ({ mutate: vi.fn() }),
  useApolloClient: () => ({ resolveClient: () => ({ readQuery: () => null, query: async () => ({ data: null }), refetchQueries: async () => [] }) })
}))

mockNuxtImport('useProject', () => () => ({
  projectId: computed(() => '1'),
  project: computed(() => ({ id: '1', labelSet: null })),
  loading: ref(false),
  loaded: computed(() => true),
  can: (right: string) => right === 'TASK_MOVE'
}))

beforeAll(async () => {
  await useNuxtApp().$i18n.setLocale('de')
})

describe('Kanban card menu', () => {
  async function menus(): Promise<ActionMenuItem[][]> {
    const page = await mountSuspended(KanbanPage, { global: { stubs: { TaskDetail: true, TaskFormModal: true, Teleport: true } } })
    await flushPromises()

    return page.findAllComponents(TaskCard).map(found => found.props('menuItems') as ActionMenuItem[])
  }

  it('ends with a red "Löschen" when the task may be deleted', async () => {
    const [own] = await menus()

    expect(own?.at(-1)).toMatchObject({ label: 'Löschen', icon: 'trash', color: 'error' })
  })

  it('has no "Löschen" otherwise', async () => {
    const [, foreign] = await menus()

    expect(foreign?.some(item => item.label === 'Löschen')).toBe(false)
  })
})

describe('Kanban: closed columns (Auftrag 144)', () => {
  it('starts with ideas and planned tasks closed, with their number, and opens them', async () => {
    localStorage.clear()
    answer.value = board({
      IDEA: [card('5', true), card('6', true), card('7', true)],
      PLANNED: Array.from({ length: 5 }, (_, index) => card(String(index + 10), true)),
      OPEN: [card('1', true)]
    })
    const page = await mountSuspended(KanbanPage, { global: { stubs: { TaskDetail: true, TaskFormModal: true, Teleport: true } } })
    await flushPromises()

    expect(page.findAll('[data-kanban-tab]').map(tab => tab.attributes('aria-label'))).toEqual(['Spalte «Idee» öffnen, 3 Tasks', 'Spalte «Geplant» öffnen, 5 Tasks'])

    await page.find('[data-kanban-tab="IDEA"]').trigger('click')
    await flushPromises()

    expect(page.find('[data-kanban-tab="IDEA"]').exists()).toBe(false)
    expect(page.find('[data-kanban-column="IDEA"]').findAll('.task-card')).toHaveLength(3)
    expect(JSON.parse(localStorage.getItem('mollo.kanban.closedColumns')!)).toEqual(['PLANNED'])
  })
})
