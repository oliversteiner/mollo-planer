import { useMutation } from '@vue/apollo-composable'
import { archiveContactMutation, createContactMutation, updateContactMutation } from '../graphql/contacts'
import type { ContactInput } from '../graphql/generated/graphql'

/** The help anchors of the address book (`data-help`); the done events carry the same ids. */
export const HELP_CONTACT_CREATE = 'addressbook.create'
export const HELP_CONTACT_UPDATE = 'addressbook.update'
export const HELP_CONTACT_ARCHIVE = 'addressbook.archive'

/** Tells the help that an action is done, after the answer of the server. */
function done(id: string): void {
  window.dispatchEvent(new CustomEvent('help:done', { detail: { id } }))
}

/** Writes contacts. Every list and page that shows contacts is asked again, also one with a query of the app. */
export function useContactStore() {
  const { mutate: create } = useMutation(createContactMutation, { refetchQueries: 'active', awaitRefetchQueries: true })
  const { mutate: update } = useMutation(updateContactMutation, { refetchQueries: 'active', awaitRefetchQueries: true })
  const { mutate: archive } = useMutation(archiveContactMutation, { refetchQueries: 'active' })

  /** Creates a contact, or changes the one with this id; returns its id. Throws what the server refuses. */
  async function save(input: ContactInput, id?: string): Promise<string | undefined> {
    const saved = id
      ? (await update({ id, input }))?.data?.updateContact.id
      : (await create({ input }))?.data?.createContact.id

    if (saved) {
      done(id ? HELP_CONTACT_UPDATE : HELP_CONTACT_CREATE)
    }

    return saved
  }

  /** Archives a contact or brings it back; false if the server refused (the app has shown why). */
  async function setArchived(id: string, archived: boolean): Promise<boolean> {
    const result = await archive({ id, archived }).catch(() => null)

    if (!result?.data) {
      return false
    }

    done(HELP_CONTACT_ARCHIVE)

    return true
  }

  return { save, setArchived }
}
