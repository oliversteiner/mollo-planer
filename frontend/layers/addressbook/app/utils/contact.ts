import type { ContactKind, Locale } from '../graphql/generated/graphql'

/** The address of a contact, as the server gives it. */
export interface ContactAddress {
  company?: string | null
  name: string
  street: string
  houseNumber?: string | null
  postalCode: string
  city: string
  country: string
}

/** A contact of the address book. An app may hand in its own objects with more fields. */
export interface Contact extends ContactAddress {
  id: string
  kind: ContactKind
  email?: string | null
  phone?: string | null
  locale: Locale
  notes?: string | null
  archived: boolean
}

/** The name people look for: the company, else the person. */
export function contactName(contact: Pick<ContactAddress, 'company' | 'name'>): string {
  return contact.company || contact.name
}

/**
 * The postal code and the town. Within the home country the code stands alone; abroad (Germany and Austria as well as
 * the rest) the ISO code of the country goes before it, as in «DE-10115 Berlin».
 */
export function townLine(address: Pick<ContactAddress, 'postalCode' | 'city' | 'country'>, homeCountry = 'CH'): string {
  return `${address.country === homeCountry ? '' : `${address.country}-`}${address.postalCode} ${address.city}`
}

/** The lines of an address as they stand on an envelope; a part that is missing leaves no empty line. */
export function addressLines(address: ContactAddress, homeCountry = 'CH'): string[] {
  return [
    address.company ?? '',
    address.name,
    [address.street, address.houseNumber].filter(Boolean).join(' '),
    townLine(address, homeCountry)
  ].filter(line => line !== '')
}
