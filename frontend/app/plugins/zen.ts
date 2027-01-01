import { useQuery } from '@vue/apollo-composable'
import { sidebarProjectsQuery } from '~/graphql/projects'
import { plannerZenAreas, projectIdOf, projectPageOf } from '~/utils/zen-area'

/**
 * What the planner tells the zen view of the kit (layers/core, useZen and useViewMode; Auftrag 155): its content areas with
 * their names and rights, and how the address names a task or todo in focus.
 */
export default defineNuxtPlugin(() => {
  registerZenAreas(plannerZenAreas, () => {
    const { t } = useI18n()
    const { can, viewer } = useViewer()
    const { result } = useQuery(sidebarProjectsQuery, null, { fetchPolicy: 'cache-first', enabled: computed(() => viewer.value !== null) })
    const projects = computed(() => new Map((result.value?.projects ?? []).map(project => [project.id, project.name])))

    return {
      allowed: (path) => {
        const right = routeRight(path)
        const id = projectIdOf(path)

        return (right === null || can(right)) && (id === null || projects.value.has(id))
      },
      label: (path) => {
        const id = projectIdOf(path)

        if (id !== null) {
          const page = projectPageOf(path)

          return `${projects.value.get(id) ?? t('nav.projects')}, ${t(`project.tabs.${page === 'kanban' ? 'tasks' : page || 'milestones'}`)}`
        }

        const keys: Record<string, string> = { '/': 'nav.dashboard', '/my-tasks': 'nav.myTasks', '/ideas': 'nav.ideas', '/assistant': 'nav.assistant' }

        return t(keys[path] ?? 'nav.myTasks')
      }
    }
  })

  // The task stays open beside the board when the focus is left; the todo is only there in focus.
  registerFocusTarget('task', { query: 'task', stays: true })
  registerFocusTarget('todo', { query: 'todo', stays: false })
})
