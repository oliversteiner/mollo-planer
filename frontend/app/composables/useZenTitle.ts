import { useQuery } from '@vue/apollo-composable'
import { zenProjectQuery } from '~/graphql/zen'

/** The title in the frame of the zen view: the name of the project whose page is open. */
export function useZenTitle() {
  const route = useRoute()
  const inProject = computed(() => route.path.startsWith('/projects/'))
  const projectId = computed(() => (typeof route.params.id === 'string' ? route.params.id : null))
  const { result } = useQuery(zenProjectQuery, () => ({ id: projectId.value ?? '' }), () => ({ enabled: projectId.value !== null && inProject.value }))

  return computed(() => (inProject.value ? result.value?.project?.name ?? null : null))
}
