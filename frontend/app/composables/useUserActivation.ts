import { useMutation } from '@vue/apollo-composable'
import { deactivateUserMutation, reactivateUserMutation } from '~/graphql/admin'
import { helpDone } from '~/utils/help-done'

/** Help ids: the dialogs on Administration → Benutzer and the completed events. */
export const HELP_DEACTIVATE_USER = 'admin.user.deactivate'
export const HELP_REACTIVATE_USER = 'admin.user.reactivate'

/**
 * Deactivates a person and lets them in again (Auftrag 111). Both need a recent password confirmation; the server
 * refuses the own account, the last admin and an agent, and the message of the refusal says why.
 */
export function useUserActivation() {
  const options = { refetchQueries: 'active' as const, awaitRefetchQueries: true }
  const { mutate: runDeactivate } = useMutation(deactivateUserMutation, options)
  const { mutate: runReactivate } = useMutation(reactivateUserMutation, options)

  async function deactivate(userId: string): Promise<void> {
    await runDeactivate({ userId })
    helpDone(HELP_DEACTIVATE_USER)
  }

  async function reactivate(userId: string): Promise<void> {
    await runReactivate({ userId })
    helpDone(HELP_REACTIVATE_USER)
  }

  return { deactivate, reactivate }
}
