import { mockNuxtImport, mountSuspended } from '@nuxt/test-utils/runtime'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { defineComponent, h, ref } from 'vue'

/** Who is offered as the assignee of a task (Auftrag 111): no deactivated member, except the one the task has. */
vi.mock('@vue/apollo-composable', () => ({ useQuery: () => ({ result: ref(undefined) }) }))
mockNuxtImport('useProject', () => () => ({ projectId: ref('1'), can: (right: string) => right === 'TASK_ASSIGN' }))
mockNuxtImport('useViewer', () => () => ({ viewer: ref({ id: '1' }) }))
mockNuxtImport('useRoles', () => () => ({ roles: ref([]) }))

const members = [
  { id: '1', name: 'Anna', isActive: true },
  { id: '2', name: 'Ben', isActive: false },
  { id: '3', name: 'Cara', isActive: false }
]

async function offered(current: string | null): Promise<string[]> {
  let names: string[] = []
  await mountSuspended(defineComponent({
    setup() {
      const { groups } = useAssigneeChoice(() => members, () => true, () => current)
      names = groups.value.flatMap(group => group.people.map(person => person.name))

      return () => h('div')
    }
  }))

  return names
}

describe('assignee choice', () => {
  beforeEach(() => useNuxtApp().$i18n.setLocale('de'))

  it('leaves deactivated members out', async () => {
    expect(await offered(null)).toEqual(['Anna'])
  })

  it('keeps the one who has the task', async () => {
    expect(await offered('3')).toEqual(['Anna', 'Cara'])
  })
})
