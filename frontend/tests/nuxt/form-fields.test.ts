import { mountSuspended } from '@nuxt/test-utils/runtime'
import { describe, expect, it } from 'vitest'
import FormCheckbox from '~/components/form/Checkbox.vue'
import FormInput from '~/components/form/Input.vue'
import FormSelect from '~/components/form/Select.vue'
import FormSwitch from '~/components/form/Switch.vue'
import FormTextarea from '~/components/form/Textarea.vue'
import { iconLabel } from './support/names'

/** A wa-* element as Vue sets it: properties, not attributes. */
type Field = HTMLElement & { value: string, label: string, hint: string, checked: boolean, required: boolean, type: string, name: string }

/** `validity` is a getter of wa-input (it reads the inner input): replace it on the instance. */
const setValidity = (element: Element, badInput: boolean) => {
  Object.defineProperty(element, 'validity', { value: { badInput }, configurable: true })
}

const field = (wrapper: { element: Element }) => wrapper.element as Field

describe('FormInput', () => {
  it('shows value and label and passes other attributes to the wa-input', async () => {
    const input = await mountSuspended(FormInput, {
      props: { modelValue: 'ada@example.org', label: 'E-Mail', hint: 'Dienstadresse' },
      attrs: { type: 'email', name: 'email', required: true }
    })

    expect(input.element.tagName).toBe('WA-INPUT')
    expect(field(input).value).toBe('ada@example.org')
    expect(field(input).label).toBe('E-Mail')
    expect(field(input).hint).toBe('Dienstadresse')
    expect(field(input).type).toBe('email')
    expect(field(input).name).toBe('email')
    expect(field(input).required).toBe(true)
  })

  it('writes a given placeholder as an attribute too, so the theme keeps the label above it (141 B)', async () => {
    const repository = await mountSuspended(FormInput, { props: { modelValue: '', label: 'Repository' }, attrs: { placeholder: 'owner/name' } })

    expect(repository.element.getAttribute('placeholder')).toBe('owner/name')
    expect((repository.element as HTMLInputElement).placeholder).toBe('owner/name')
  })

  it('gives date fields an empty placeholder, so the label stays above the browser placeholder', async () => {
    const date = await mountSuspended(FormInput, { props: { modelValue: '', label: 'Fällig' }, attrs: { type: 'date' } })
    const text = await mountSuspended(FormInput, { props: { modelValue: '', label: 'Titel' }, attrs: { type: 'text' } })

    expect(date.element.getAttribute('placeholder')).toBe('')
    expect(text.element.hasAttribute('placeholder')).toBe(false)
  })

  it.each(['date', 'time', 'datetime-local', 'month', 'week'])('preserves an explicit placeholder for %s fields', async (type) => {
    const input = await mountSuspended(FormInput, { attrs: { type, placeholder: 'Choose a value' } })

    expect((input.element as HTMLElement & { placeholder: string }).placeholder).toBe('Choose a value')
  })

  it.each(['date', 'month', 'time'])('flags an incomplete %s instead of dropping it silently (F1)', async (type) => {
    const input = await mountSuspended(FormInput, { props: { modelValue: '2026-12-17', label: 'Fällig' }, attrs: { type } })
    const element = input.element as HTMLElement & { setCustomValidity: (message: string) => void }
    const messages: string[] = []
    element.setCustomValidity = message => messages.push(message)

    // Only the month was changed: the browser gives "" and badInput.
    setValidity(element, true)
    await input.trigger('input')

    expect(messages.at(-1)).toMatch(/unvollständig|incomplete/i)
    expect(input.find('[data-form-error]').exists()).toBe(true)
    expect(input.attributes('aria-invalid')).toBe('true')

    // Completed again: the message goes away and the field is valid.
    setValidity(element, false)
    await input.trigger('input')

    expect(messages.at(-1)).toBe('')
    expect(input.find('[data-form-error]').exists()).toBe(false)
  })

  it('clears the custom validity when the value is changed from outside (F1)', async () => {
    const input = await mountSuspended(FormInput, { props: { modelValue: '2026-12-17', label: 'Fällig' }, attrs: { type: 'date' } })
    const element = input.element as HTMLElement & { setCustomValidity: (message: string) => void }
    const messages: string[] = []
    element.setCustomValidity = message => messages.push(message)

    setValidity(element, true)
    await input.trigger('input')
    expect(messages.at(-1)).not.toBe('')

    // The form sets another date (for example a reset): the old complaint must go, also for the form.
    await input.setProps({ modelValue: '2026-12-20' })

    expect(messages.at(-1)).toBe('')
    expect(input.find('[data-form-error]').exists()).toBe(false)
  })

  it('does not check text fields for an incomplete date', async () => {
    const input = await mountSuspended(FormInput, { props: { modelValue: 'x', label: 'Titel' }, attrs: { type: 'text' } })
    const element = input.element as HTMLElement & { setCustomValidity: (message: string) => void }
    const messages: string[] = []
    element.setCustomValidity = message => messages.push(message)
    setValidity(element, true)
    await input.trigger('input')

    expect(messages).toEqual([])
  })

  it('writes autofocus as an attribute, wa-dialog looks for it (Auftrag 151, T8)', async () => {
    const input = await mountSuspended(FormInput, { attrs: { autofocus: '' } })
    const other = await mountSuspended(FormInput)

    expect(input.get('wa-input').attributes('autofocus')).toBe('')
    expect(other.get('wa-input').attributes('autofocus')).toBeUndefined()
  })

  it('toggles password visibility without changing the value', async () => {
    const input = await mountSuspended(FormInput, { props: { modelValue: 'secret' }, attrs: { type: 'password' } })
    const button = input.get('wa-button')

    expect(field(input).type).toBe('password')
    expect((button.element as HTMLElement & { type: string }).type).toBe('button')
    expect(iconLabel(button)).toBe('Passwort anzeigen')
    expect((button.get('wa-icon').element as HTMLElement & { name: string }).name).toBe('eye')

    await button.trigger('click')

    expect(field(input).type).toBe('text')
    expect(field(input).value).toBe('secret')
    expect(iconLabel(button)).toBe('Passwort verbergen')
    expect((button.get('wa-icon').element as HTMLElement & { name: string }).name).toBe('eye-slash')

    await button.trigger('click')

    expect(field(input).type).toBe('password')
    expect(field(input).value).toBe('secret')
    expect(input.emitted('update:modelValue')).toBeUndefined()
  })

  it('does not show a password toggle for other input types', async () => {
    const input = await mountSuspended(FormInput, { attrs: { type: 'text' } })

    expect(input.find('wa-button').exists()).toBe(false)
  })

  it('prevents the password toggle click from reaching the form', async () => {
    const input = await mountSuspended(FormInput, { attrs: { type: 'password' } })
    let bubbled = false
    input.element.addEventListener('click', () => {
      bubbled = true
    })
    const click = new MouseEvent('click', { bubbles: true, cancelable: true })

    input.get('wa-button').element.dispatchEvent(click)

    expect(click.defaultPrevented).toBe(true)
    expect(bubbled).toBe(false)
  })

  it('writes what the user types back with v-model', async () => {
    const input = await mountSuspended(FormInput, { props: { modelValue: '' } })

    field(input).value = 'Hallo'
    input.element.dispatchEvent(new Event('input'))

    expect(input.emitted('update:modelValue')).toEqual([['Hallo']])
  })

  it('shows the message from the server instead of the hint and marks the field invalid', async () => {
    const input = await mountSuspended(FormInput, { props: { modelValue: '', hint: 'Dienstadresse', error: 'Die E-Mail ist ungültig.' } })

    expect(input.find('[slot="hint"][data-form-error]').text()).toBe('Die E-Mail ist ungültig.')
    expect(field(input).hint).toBeFalsy()
    expect(input.attributes('aria-invalid')).toBe('true')
    expect(input.attributes('data-invalid')).toBe('')

    await input.setProps({ error: undefined })

    expect(input.find('[data-form-error]').exists()).toBe(false)
    expect(input.attributes('aria-invalid')).toBeUndefined()
    expect(field(input).hint).toBe('Dienstadresse')
  })

  it('shows the message as text, never as HTML', async () => {
    const input = await mountSuspended(FormInput, { props: { modelValue: '', error: '<img src=x onerror=alert(1)>' } })

    expect(input.find('img').exists()).toBe(false)
    expect(input.find('[data-form-error]').text()).toBe('<img src=x onerror=alert(1)>')
  })
})

describe('FormTextarea', () => {
  it('writes what the user types back with v-model and shows a message', async () => {
    const area = await mountSuspended(FormTextarea, { props: { modelValue: 'a', error: 'Zu lang.' } })

    field(area).value = 'ab'
    area.element.dispatchEvent(new Event('input'))

    expect(area.element.tagName).toBe('WA-TEXTAREA')
    expect(area.emitted('update:modelValue')).toEqual([['ab']])
    expect(area.find('[data-form-error]').text()).toBe('Zu lang.')
  })
})

describe('FormSelect', () => {
  const items = [{ label: 'Admin', value: 'ADMIN' }, { label: 'Mitglied', value: 'MEMBER', disabled: true }]

  it('lists the items as options and selects the value', async () => {
    const select = await mountSuspended(FormSelect, { props: { modelValue: 'ADMIN', items, label: 'Rolle' } })
    const options = select.findAll('wa-option')

    expect(select.element.tagName).toBe('WA-SELECT')
    expect(options.map(option => option.text())).toEqual(['Admin', 'Mitglied'])
    expect((options[1]!.element as unknown as { disabled: boolean }).disabled).toBe(true)
    expect(field(select).value).toBe('ADMIN')
  })

  it('writes the chosen value back with v-model', async () => {
    const select = await mountSuspended(FormSelect, { props: { modelValue: 'ADMIN', items: items.map(item => ({ ...item, disabled: false })) } })

    field(select).value = 'MEMBER'
    select.element.dispatchEvent(new Event('change'))

    expect(select.emitted('update:modelValue')).toEqual([['MEMBER']])
  })

  it('can disable the select', async () => {
    const select = await mountSuspended(FormSelect, { props: { modelValue: '', items, disabled: true } })

    expect((select.element as unknown as { disabled: boolean }).disabled).toBe(true)
  })
})

describe.each([
  ['FormCheckbox', FormCheckbox, 'WA-CHECKBOX'],
  ['FormSwitch', FormSwitch, 'WA-SWITCH']
] as const)('%s', (_name, anyBox, tag) => {
  /** Both take the same props; one type keeps TypeScript from a too complex union. */
  const component = anyBox as typeof FormCheckbox

  it('shows the label and the state and writes a change back with v-model', async () => {
    const box = await mountSuspended(component, { props: { modelValue: false, label: 'Mails senden', hint: 'Nur bei Zuweisung' } })

    expect(box.element.tagName).toBe(tag)
    expect(box.text()).toBe('Mails senden')
    expect(field(box).hint).toBe('Nur bei Zuweisung')
    expect(field(box).checked).toBe(false)

    field(box).checked = true
    box.element.dispatchEvent(new Event('change'))

    expect(box.emitted('update:modelValue')).toEqual([[true]])
  })

  it('takes the label from the slot as well', async () => {
    const box = await mountSuspended(component, { props: { modelValue: true }, slots: { default: 'Eigener <b>Text</b>' } })

    expect(box.find('b').text()).toBe('Text')
    expect(field(box).checked).toBe(true)
  })
})

describe('hidden label', () => {
  it('keeps the label for screen readers and hides it from view', async () => {
    const input = await mountSuspended(FormInput, { props: { modelValue: '', label: 'Suchen', hideLabel: true } })
    const select = await mountSuspended(FormSelect, { props: { modelValue: null, items: [], label: 'Status', hideLabel: true } })

    expect(field(input).label).toBe('Suchen')
    expect(input.classes()).toContain('wa-visually-hidden-label')
    expect(field(select).label).toBe('Status')
    expect(select.classes()).toContain('wa-visually-hidden-label')
  })
})
