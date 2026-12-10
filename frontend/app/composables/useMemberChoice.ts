import type { NamedRole } from '~/composables/useRoles'

/** The key of the role every agent account has, and only agents (Auftrag 58). */
export const AGENT_ROLE = 'agent'

/**
 * The choice «person + role» when a member is added, for «Projekt › Mitglieder» and for «Neues Projekt» (Auftrag 89).
 * The rule lives here once: an agent has the role Agent, fixed; for a person «Agent» is not offered.
 * Who may grant which role beyond that is decided by the caller (`filterRoles`) and by the backend.
 */
export function useMemberChoice<TRole extends NamedRole>(options: {
  candidates: Ref<readonly { id: string, isAgent?: boolean | null }[]>
  roles: Ref<readonly TRole[]>
  defaultKey: Ref<string>
  /** Narrows the roles a person may be given (for example by the rights of the viewer); `currentKey` stays offered. */
  filterRoles?: (roles: readonly TRole[], currentKey: string | undefined) => readonly TRole[]
}) {
  const roleName = useRoleName()

  const userId = ref<string | null>(null)
  const role = ref('')

  /** The chosen person is an agent: the role is Agent, and it cannot be changed. */
  const isAgent = computed(() => options.candidates.value.some(person => person.id === userId.value && person.isAgent))

  /** The roles to choose from for a member who has `currentKey` (none for a new one) and is or is not an agent. */
  function roleItemsFor(currentKey: string | undefined, forAgent: boolean): { label: string, value: string }[] {
    if (forAgent) {
      const agentRole = options.roles.value.find(entry => entry.key === AGENT_ROLE)

      return agentRole ? [{ label: roleName(agentRole), value: agentRole.key }] : []
    }

    const offered = options.filterRoles ? options.filterRoles(options.roles.value, currentKey) : options.roles.value

    return offered
      .filter(entry => entry.key !== AGENT_ROLE || entry.key === currentKey)
      .map(entry => ({ label: roleName(entry), value: entry.key }))
  }

  const roleItems = computed(() => roleItemsFor(undefined, isAgent.value))

  /** The role a new person starts with: the default role, never Agent. */
  const startRole = computed(() => (options.defaultKey.value === AGENT_ROLE ? '' : options.defaultKey.value))

  watch([options.defaultKey, isAgent], ([, agent], [, wasAgent]) => {
    if (agent) {
      role.value = AGENT_ROLE
    } else if (!role.value || wasAgent || role.value === AGENT_ROLE) {
      role.value = startRole.value
    }
  }, { immediate: true })

  /** Back to an empty choice, after adding or when a dialog opens. */
  function reset(): void {
    userId.value = null
    role.value = startRole.value
  }

  return { userId, role, isAgent, roleItems, roleItemsFor, reset }
}
