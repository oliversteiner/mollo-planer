import { mountSuspended } from '@nuxt/test-utils/runtime'
import { beforeAll, beforeEach, describe, expect, it, vi } from 'vitest'
import ContactFormModal from '#layers/addressbook/app/components/addressbook/ContactFormModal.vue'
import ContactList from '#layers/addressbook/app/components/addressbook/ContactList.vue'
import ContactSelect from '#layers/addressbook/app/components/addressbook/ContactSelect.vue'
import type { Contact } from '#layers/addressbook/app/utils/contact'
import { installElementInternals } from './support/element-internals'

/** The address book of the kit (Auftrag 135 B): form, list and choice, without anything of the planner. */
const { mutate } = vi.hoisted(() => ({ mutate: vi.fn() }))

vi.mock('@vue/apollo-composable', () => ({
  useQuery: () => ({ result: { value: undefined }, loading: { value: false } }),
  useMutation: () => ({ mutate })
}))

installElementInternals()

const contact = (id: string, values: Partial<Contact> = {}): Contact => ({ id, kind: 'ORGANIZATION', company: null, name: 'Anna Beispiel', street: 'Seeweg', houseNumber: '1', postalCode: '3000', city: 'Bern', country: 'CH', email: null, phone: null, locale: 'DE', notes: null, archived: false, ...values })
const contacts = [contact('1', { company: 'Alpen AG', name: 'Erika Muster' }), contact('2', { name: 'Berta Müller', kind: 'PERSON', city: 'Zürich' })]

const helpDone: string[] = []

beforeAll(async () => {
  await useNuxtApp().$i18n.setLocale('de')
  window.addEventListener('help:done', event => helpDone.push((event as CustomEvent<{ id: string }>).detail.id))
})

beforeEach(() => {
  helpDone.length = 0
  mutate.mockReset().mockResolvedValue({ data: { createContact: { id: '9' }, updateContact: { id: '2' }, archiveContact: { id: '1', archived: true } } })
})

describe('contact form', () => {
  const mount = (props: Record<string, unknown>) => mountSuspended(ContactFormModal, { props: { open: true, ...props } as never })
  type Form = Awaited<ReturnType<typeof mount>>
  const type = async (form: Form, name: string, value: string) => {
    form.findAllComponents({ name: 'FormInput' }).find(field => field.attributes('name') === name)!.vm.$emit('update:modelValue', value)
    await form.vm.$nextTick()
  }
  const kind = (form: Form) => form.findAllComponents({ name: 'FormSelect' })[0]!

  it('lets the type of a new contact follow the company until somebody chooses it', async () => {
    const form = await mount({})
    expect(kind(form).props('modelValue')).toBe('PERSON')

    await type(form, 'company', 'Alpen AG')
    expect(kind(form).props('modelValue')).toBe('ORGANIZATION')

    kind(form).vm.$emit('update:modelValue', 'PERSON')
    await type(form, 'company', 'Alpen AG Bern')
    expect(kind(form).props('modelValue')).toBe('PERSON')
  })

  it('sends type and phone, and tells the help and the page after the answer', async () => {
    const form = await mount({})
    await type(form, 'name', 'Anna Beispiel')
    await type(form, 'phone', ' 031 000 00 00 ')
    await form.find('form').trigger('submit')
    await vi.waitFor(() => expect(form.emitted('saved')).toEqual([['9', 'Anna Beispiel']]))

    expect(mutate.mock.calls[0]![0].input).toMatchObject({ kind: 'PERSON', company: null, phone: '031 000 00 00', country: 'CH', locale: 'DE' })
    expect(helpDone).toEqual(['addressbook.create'])
  })

  it('shows the words of the app and keeps the type of a contact that is changed', async () => {
    const form = await mount({ contact: contacts[1], texts: { edit: 'Kunde bearbeiten' } })
    expect(form.find('wa-dialog').attributes('label') ?? (form.find('wa-dialog').element as HTMLElement & { label: string }).label).toBe('Kunde bearbeiten')

    await form.find('form').trigger('submit')
    await vi.waitFor(() => expect(helpDone).toEqual(['addressbook.update']))
    expect(mutate.mock.calls[0]![0]).toMatchObject({ id: '2', input: { kind: 'PERSON' } })
  })
})

describe('contact list', () => {
  it('finds by company, person, town, without accents', async () => {
    const list = await mountSuspended(ContactList, { props: { contacts } as never })
    expect(list.findAll('li')).toHaveLength(2)

    list.findComponent({ name: 'FormInput' }).vm.$emit('update:modelValue', 'muller zurich')
    await list.vm.$nextTick()
    expect(list.findAll('li').map(row => row.text())).toEqual([expect.stringContaining('Berta Müller')])

    list.findComponent({ name: 'FormInput' }).vm.$emit('update:modelValue', 'nobody')
    await list.vm.$nextTick()
    expect(list.text()).toContain('Kein Kontakt gefunden.')
  })

  it('archives through its menu and tells the page only when the server did it', async () => {
    const list = await mountSuspended(ContactList, { props: { contacts } as never })
    const archive = (list.findComponent({ name: 'ActionMenu' }).props('items') as { help: string, onSelect: () => void }[][])[0]![1]!
    expect(archive.help).toBe('addressbook.archive')

    mutate.mockRejectedValueOnce(new Error('refused'))
    archive.onSelect()
    await new Promise(resolve => setTimeout(resolve))
    expect(list.emitted('archived')).toBeUndefined()
    expect(helpDone).toEqual([])

    archive.onSelect()
    await vi.waitFor(() => expect(list.emitted('archived')).toHaveLength(1))
    expect(helpDone).toEqual(['addressbook.archive'])
  })
})

describe('contact select', () => {
  const mount = (modelValue: string | null = null) => mountSuspended(ContactSelect, { props: { contacts, label: 'Kontakt', modelValue } as never })

  it('searches, moves with the arrow keys and takes the hit with Enter', async () => {
    const select = await mount()
    const input = select.find('input')
    await input.setValue('b')
    expect(input.attributes('aria-expanded')).toBe('true')
    expect(select.findAll('[role="option"]')).toHaveLength(2)

    await input.trigger('keydown', { key: 'ArrowUp' })
    expect(input.attributes('aria-activedescendant')).toBe(select.findAll('[role="option"]')[1]!.attributes('id'))
    await input.trigger('keydown', { key: 'Enter' })

    expect(select.emitted('update:modelValue')).toEqual([['2']])
    expect(input.element.value).toBe('Berta Müller')
    expect(input.attributes('aria-expanded')).toBe('false')
  })

  it('shows all contacts when it is opened with a choice, and Escape keeps the choice', async () => {
    const select = await mount('1')
    const input = select.find('input')
    expect(input.element.value).toBe('Alpen AG')

    await input.trigger('click')
    expect(select.findAll('[role="option"]')).toHaveLength(2)
    await input.setValue('xyz')
    expect(select.text()).toContain('Kein Kontakt gefunden.')
    await input.trigger('keydown', { key: 'Escape' })
    expect(input.element.value).toBe('Alpen AG')
    expect(select.emitted('update:modelValue')).toBeUndefined()
  })

  it('takes an empty field as no contact and drops a text that is no choice', async () => {
    const select = await mount('1')
    await select.find('input').setValue('something')
    await select.find('input').trigger('blur')
    expect(select.find('input').element.value).toBe('Alpen AG')

    await select.find('input').setValue('')
    await select.find('input').trigger('blur')
    expect(select.emitted('update:modelValue')).toEqual([[null]])
  })
})
