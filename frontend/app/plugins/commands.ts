import { useQuery } from '@vue/apollo-composable'
import { sidebarProjectsQuery } from '~/graphql/projects'

/**
 * What the planner puts into the command palette of the kit (layers/core, useCommands; Auftrag 155): signing out, its pages
 * with the rights of the menu, its projects, and the search by reference.
 */
export default defineNuxtPlugin(() => {
  registerCommandGroup({ key: 'project', label: 'command.group.project', order: 40 })

  registerCommands(() => {
    const { t } = useI18n()
    const { viewer, logout } = useViewer()
    const { result } = useQuery(sidebarProjectsQuery, null, { fetchPolicy: 'cache-first', enabled: computed(() => viewer.value !== null) })
    const go = async (to: string): Promise<void> => {
      await navigateTo(to)
    }

    return () => [
      ...accountCommands(key => t(key), logout),
      ...pageCommands(key => t(key), go),
      ...projectCommands(result.value?.projects ?? [], go)
    ]
  })

  registerCommandSearch(useReferenceCommands)
})
