import { describe, expect, it } from 'vitest'
import { addressLines, contactName, townLine } from '../../layers/addressbook/app/utils/contact'
import de from '../../layers/addressbook/i18n/locales/de.json'
import en from '../../layers/addressbook/i18n/locales/en.json'

const address = { company: 'Beispiel AG', name: 'Erika Beispiel', street: 'Seeweg', houseNumber: '12a', postalCode: '3000', city: 'Bern', country: 'CH' }

describe('address of a contact', () => {
  it('has a line for each part that is there', () => {
    expect(addressLines(address)).toEqual(['Beispiel AG', 'Erika Beispiel', 'Seeweg 12a', '3000 Bern'])
    expect(addressLines({ ...address, company: null, houseNumber: null })).toEqual(['Erika Beispiel', 'Seeweg', '3000 Bern'])
  })

  it.each([
    ['CH', '3000', 'Bern', '3000 Bern'],
    ['DE', '10115', 'Berlin', 'DE-10115 Berlin'],
    ['AT', '1010', 'Wien', 'AT-1010 Wien'],
    ['FR', '75001', 'Paris', 'FR-75001 Paris']
  ])('names the country %s only abroad', (country, postalCode, city, line) => {
    expect(townLine({ country, postalCode, city })).toBe(line)
  })

  it('takes the home country of the app', () => {
    expect(townLine({ country: 'DE', postalCode: '10115', city: 'Berlin' }, 'DE')).toBe('10115 Berlin')
    expect(townLine(address, 'DE')).toBe('CH-3000 Bern')
  })

  it('goes by the company, else by the person', () => {
    expect(contactName(address)).toBe('Beispiel AG')
    expect(contactName({ company: '', name: 'Erika Beispiel' })).toBe('Erika Beispiel')
  })
})

describe('texts of the address book', () => {
  const keys = (value: object, path = ''): string[] => Object.entries(value).flatMap(([key, entry]) => typeof entry === 'object' ? keys(entry, `${path}${key}.`) : [`${path}${key}`])

  it('are there in both languages', () => {
    expect(keys(de)).toEqual(keys(en))
  })
})
