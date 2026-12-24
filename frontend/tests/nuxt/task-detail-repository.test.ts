import { mountSuspended } from '@nuxt/test-utils/runtime'
import { flushPromises } from '@vue/test-utils'
import { beforeAll, describe, expect, it, vi } from 'vitest'
import { ref } from 'vue'
import TaskDetail from '~/components/task/Detail.vue'

/** Auftrag 120 B: the task details give the repository of the project to the commit list. */
const answer = ref<Record<string, unknown>>({})

function taskIn(repository: string | null) {
  return {
    task: {
      id: '7', title: 'Bühne planen', description: null, icon: null, status: 'OPEN', boardPosition: 0, dueDate: null,
      commit: null, commits: ['83258dd0aa11'], withoutCommit: false, userStory: null, assignee: null, labels: [],
      viewerCanUpdate: true, viewerCanAssign: false, viewerCanAssignSelf: true, viewerCanDelete: false,
      todo: { id: '3', title: 'Programm', milestone: { id: '2', title: 'Fest', project: { id: '1', name: 'Sommerfest', repository, labels: [] } } },
      comments: []
    }
  }
}

vi.mock('@vue/apollo-composable', () => ({
  useQuery: () => ({ result: answer, loading: ref(false), refetch: vi.fn() }),
  useMutation: () => ({ mutate: vi.fn() }),
  useApolloClient: () => ({ resolveClient: () => ({ readQuery: () => null, query: async () => ({ data: null }), refetchQueries: async () => [] }) })
}))

beforeAll(async () => {
  await useNuxtApp().$i18n.setLocale('de')
})

describe('TaskDetail: link button of the commits', () => {
  const props = { taskId: '7', members: [], can: { move: true, comment: true } }

  it('has the button «Auf GitHub öffnen» when the project has a repository', async () => {
    answer.value = taskIn('owner/name')
    const detail = await mountSuspended(TaskDetail, { props })
    await flushPromises()

    const link = detail.find('wa-button[aria-label="Commit 83258dd auf GitHub öffnen"]')
    expect(link.exists()).toBe(true)
    expect((link.element as unknown as { href: string }).href).toBe('https://github.com/owner/name/commit/83258dd0aa11')
  })

  it('has no such button without a repository', async () => {
    answer.value = taskIn(null)
    const detail = await mountSuspended(TaskDetail, { props })
    await flushPromises()

    expect(detail.find('.commit-item').exists()).toBe(true)
    expect(detail.find('wa-button[aria-label$="auf GitHub öffnen"]').exists()).toBe(false)
  })
})
