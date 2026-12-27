import { useQuery } from '@vue/apollo-composable'
import { contactsQuery } from '../graphql/contacts'

/** The active contacts, or the archived ones, by name. */
export function useContacts(archived: MaybeRefOrGetter<boolean> = false) {
  const { result, loading } = useQuery(contactsQuery, () => ({ archived: toValue(archived) }), { fetchPolicy: 'cache-and-network' })

  return { contacts: computed(() => result.value?.contacts ?? []), loading: computed(() => loading.value && !result.value) }
}
