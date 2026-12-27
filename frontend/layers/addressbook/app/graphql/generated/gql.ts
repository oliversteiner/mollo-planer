/* eslint-disable */
import * as types from './graphql';
import type { TypedDocumentNode as DocumentNode } from '@graphql-typed-document-node/core';

/**
 * Map of all GraphQL operations in the project.
 *
 * This map has several performance disadvantages:
 * 1. It is not tree-shakeable, so it will include all operations in the project.
 * 2. It is not minifiable, so the string of a GraphQL query will be multiple times inside the bundle.
 * 3. It does not support dead code elimination, so it will add unused operations.
 *
 * Therefore it is highly recommended to use the babel or swc plugin for production.
 * Learn more about it here: https://the-guild.dev/graphql/codegen/plugins/presets/preset-client#reducing-bundle-size
 */
type Documents = {
    "\n  query AddressbookContacts($archived: Boolean) {\n    contacts(archived: $archived) {\n      id kind company name street houseNumber postalCode city country email phone locale notes archived\n    }\n  }\n": typeof types.AddressbookContactsDocument,
    "\n  query AddressbookContact($id: ID!) {\n    contact(id: $id) {\n      id kind company name street houseNumber postalCode city country email phone locale notes archived\n    }\n  }\n": typeof types.AddressbookContactDocument,
    "\n  mutation AddressbookCreateContact($input: ContactInput!) {\n    createContact(input: $input) {\n      id kind company name street houseNumber postalCode city country email phone locale notes archived\n    }\n  }\n": typeof types.AddressbookCreateContactDocument,
    "\n  mutation AddressbookUpdateContact($id: ID!, $input: ContactInput!) {\n    updateContact(id: $id, input: $input) {\n      id kind company name street houseNumber postalCode city country email phone locale notes archived\n    }\n  }\n": typeof types.AddressbookUpdateContactDocument,
    "\n  mutation AddressbookArchiveContact($id: ID!, $archived: Boolean!) {\n    archiveContact(id: $id, archived: $archived) { id archived }\n  }\n": typeof types.AddressbookArchiveContactDocument,
};
const documents: Documents = {
    "\n  query AddressbookContacts($archived: Boolean) {\n    contacts(archived: $archived) {\n      id kind company name street houseNumber postalCode city country email phone locale notes archived\n    }\n  }\n": types.AddressbookContactsDocument,
    "\n  query AddressbookContact($id: ID!) {\n    contact(id: $id) {\n      id kind company name street houseNumber postalCode city country email phone locale notes archived\n    }\n  }\n": types.AddressbookContactDocument,
    "\n  mutation AddressbookCreateContact($input: ContactInput!) {\n    createContact(input: $input) {\n      id kind company name street houseNumber postalCode city country email phone locale notes archived\n    }\n  }\n": types.AddressbookCreateContactDocument,
    "\n  mutation AddressbookUpdateContact($id: ID!, $input: ContactInput!) {\n    updateContact(id: $id, input: $input) {\n      id kind company name street houseNumber postalCode city country email phone locale notes archived\n    }\n  }\n": types.AddressbookUpdateContactDocument,
    "\n  mutation AddressbookArchiveContact($id: ID!, $archived: Boolean!) {\n    archiveContact(id: $id, archived: $archived) { id archived }\n  }\n": types.AddressbookArchiveContactDocument,
};

/**
 * The graphql function is used to parse GraphQL queries into a document that can be used by GraphQL clients.
 *
 *
 * @example
 * ```ts
 * const query = graphql(`query GetUser($id: ID!) { user(id: $id) { name } }`);
 * ```
 *
 * The query argument is unknown!
 * Please regenerate the types.
 */
export function graphql(source: string): unknown;

/**
 * The graphql function is used to parse GraphQL queries into a document that can be used by GraphQL clients.
 */
export function graphql(source: "\n  query AddressbookContacts($archived: Boolean) {\n    contacts(archived: $archived) {\n      id kind company name street houseNumber postalCode city country email phone locale notes archived\n    }\n  }\n"): (typeof documents)["\n  query AddressbookContacts($archived: Boolean) {\n    contacts(archived: $archived) {\n      id kind company name street houseNumber postalCode city country email phone locale notes archived\n    }\n  }\n"];
/**
 * The graphql function is used to parse GraphQL queries into a document that can be used by GraphQL clients.
 */
export function graphql(source: "\n  query AddressbookContact($id: ID!) {\n    contact(id: $id) {\n      id kind company name street houseNumber postalCode city country email phone locale notes archived\n    }\n  }\n"): (typeof documents)["\n  query AddressbookContact($id: ID!) {\n    contact(id: $id) {\n      id kind company name street houseNumber postalCode city country email phone locale notes archived\n    }\n  }\n"];
/**
 * The graphql function is used to parse GraphQL queries into a document that can be used by GraphQL clients.
 */
export function graphql(source: "\n  mutation AddressbookCreateContact($input: ContactInput!) {\n    createContact(input: $input) {\n      id kind company name street houseNumber postalCode city country email phone locale notes archived\n    }\n  }\n"): (typeof documents)["\n  mutation AddressbookCreateContact($input: ContactInput!) {\n    createContact(input: $input) {\n      id kind company name street houseNumber postalCode city country email phone locale notes archived\n    }\n  }\n"];
/**
 * The graphql function is used to parse GraphQL queries into a document that can be used by GraphQL clients.
 */
export function graphql(source: "\n  mutation AddressbookUpdateContact($id: ID!, $input: ContactInput!) {\n    updateContact(id: $id, input: $input) {\n      id kind company name street houseNumber postalCode city country email phone locale notes archived\n    }\n  }\n"): (typeof documents)["\n  mutation AddressbookUpdateContact($id: ID!, $input: ContactInput!) {\n    updateContact(id: $id, input: $input) {\n      id kind company name street houseNumber postalCode city country email phone locale notes archived\n    }\n  }\n"];
/**
 * The graphql function is used to parse GraphQL queries into a document that can be used by GraphQL clients.
 */
export function graphql(source: "\n  mutation AddressbookArchiveContact($id: ID!, $archived: Boolean!) {\n    archiveContact(id: $id, archived: $archived) { id archived }\n  }\n"): (typeof documents)["\n  mutation AddressbookArchiveContact($id: ID!, $archived: Boolean!) {\n    archiveContact(id: $id, archived: $archived) { id archived }\n  }\n"];

export function graphql(source: string) {
  return (documents as any)[source] ?? {};
}

export type DocumentType<TDocumentNode extends DocumentNode<any, any>> = TDocumentNode extends DocumentNode<  infer TType,  any>  ? TType  : never;