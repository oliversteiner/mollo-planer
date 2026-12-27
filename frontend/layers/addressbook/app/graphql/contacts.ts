import { graphql } from './generated'

/** Contacts of the address book. Reading needs addressbook.view, writing addressbook.manage; the server decides. */

export const contactsQuery = graphql(`
  query AddressbookContacts($archived: Boolean) {
    contacts(archived: $archived) {
      id kind company name street houseNumber postalCode city country email phone locale notes archived
    }
  }
`)

export const contactQuery = graphql(`
  query AddressbookContact($id: ID!) {
    contact(id: $id) {
      id kind company name street houseNumber postalCode city country email phone locale notes archived
    }
  }
`)

export const createContactMutation = graphql(`
  mutation AddressbookCreateContact($input: ContactInput!) {
    createContact(input: $input) {
      id kind company name street houseNumber postalCode city country email phone locale notes archived
    }
  }
`)

export const updateContactMutation = graphql(`
  mutation AddressbookUpdateContact($id: ID!, $input: ContactInput!) {
    updateContact(id: $id, input: $input) {
      id kind company name street houseNumber postalCode city country email phone locale notes archived
    }
  }
`)

export const archiveContactMutation = graphql(`
  mutation AddressbookArchiveContact($id: ID!, $archived: Boolean!) {
    archiveContact(id: $id, archived: $archived) { id archived }
  }
`)
