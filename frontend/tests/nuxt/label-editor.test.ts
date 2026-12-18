import { mountSuspended } from '@nuxt/test-utils/runtime'
import { beforeAll, describe, expect, it } from 'vitest'
import LabelEditor from '~/components/label/Editor.vue'
import type { LabelRow } from '~/utils/labels'
import { rowFromLabel } from '~/utils/labels'

beforeAll(async () => {
  await useNuxtApp().$i18n.setLocale('de')
})

const rows = (): LabelRow[] => [
  rowFromLabel({ key: 'bug', names: [{ locale: 'DE', name: 'Fehler' }, { locale: 'EN', name: 'Bug' }], category: 'type', color: 'RED' }),
  rowFromLabel({ key: 'idee', names: [{ locale: 'DE', name: 'Idee' }], category: 'type', color: 'BLUE' })
]

async function mountEditor(modelValue: LabelRow[], props: Record<string, unknown> = {}) {
  const updates: LabelRow[][] = []
  const editor = await mountSuspended(LabelEditor, {
    props: { 'modelValue': modelValue, 'required': 'DE', 'onUpdate:modelValue': (value: LabelRow[]) => updates.push(value), ...props }
  })

  return { editor, updates }
}

describe('LabelEditor', () => {
  it('shows a field per language, one of them required', async () => {
    const { editor } = await mountEditor(rows())
    const inputs = editor.findAll('wa-input[data-locale]')

    expect(inputs).toHaveLength(4)
    const required = (locale: string) => inputs.filter(input => input.attributes('data-locale') === locale).map(input => (input.element as unknown as { required: boolean }).required)

    expect(required('DE')).toEqual([true, true])
    expect(required('EN')).toEqual([false, false])
  })

  it('shows a message about a language at the field of that language (F6.1)', async () => {
    const { editor } = await mountEditor(rows(), { errors: { 'labels.1.names.en': 'Doppelt', 'labels.0.names.de': 'Fehlt' } })
    const error = (locale: string, row: number) => editor.findAll('wa-input[data-locale]').filter(input => input.attributes('data-locale') === locale)[row]!.find('[data-form-error]').exists() ? editor.findAll('wa-input[data-locale]').filter(input => input.attributes('data-locale') === locale)[row]!.find('[data-form-error]').text() : undefined

    expect(error('EN', 1)).toBe('Doppelt')
    expect(error('DE', 1)).toBeUndefined()
    expect(error('DE', 0)).toBe('Fehlt')
    expect(error('EN', 0)).toBeUndefined()
  })

  it('shows a message about the names without a language at the required language', async () => {
    const { editor } = await mountEditor(rows(), { errors: { 'labels.1.names': 'Etwas' } })
    const first = editor.findAll('wa-input[data-locale]').filter(input => input.attributes('data-locale') === 'DE')[1]!

    expect(first.find('[data-form-error]').text()).toBe('Etwas')
  })

  it('adds a row in the category of the one above, with a free colour', async () => {
    const { editor, updates } = await mountEditor(rows())

    await editor.findAll('wa-button').find(button => button.text() === 'Label hinzufügen')!.trigger('click')

    expect(updates.at(-1)).toHaveLength(3)
    expect(updates.at(-1)![2]).toMatchObject({ category: 'type', names: { DE: '', EN: '' } })
    expect(updates.at(-1)![2]!.color).not.toBe('RED')
  })

  it('moves and removes rows', async () => {
    const { editor, updates } = await mountEditor(rows())

    await editor.find('wa-button[aria-label="«Idee» nach oben"]').trigger('click')
    expect(updates.at(-1)!.map(row => row.key)).toEqual(['idee', 'bug'])

    await editor.find('wa-button[aria-label="«Fehler» entfernen"]').trigger('click')
    expect(updates.at(-1)!.map(row => row.key)).toEqual(['idee'])
  })

  it('says what is missing and what a missing translation means', async () => {
    const missing = rowFromLabel({ key: 'x', names: [{ locale: 'EN', name: 'Only English' }], color: 'RED' })
    const { editor } = await mountEditor([...rows(), missing])

    expect(editor.text()).toContain('Der Name in Deutsch fehlt.')
    expect(editor.text()).toContain('Ohne Namen in Englisch erscheint das Label dort mit dem Namen in Deutsch.')
  })

  it('stops adding at 30 labels and shows the message of the server for a row', async () => {
    const many = Array.from({ length: 30 }, (_, index) => rowFromLabel({ key: `l${index}`, names: [{ locale: 'DE', name: `L${index}` }], color: 'GRAY' }))
    const { editor } = await mountEditor(many, { errors: { 'labels.1.names': 'Jeder Name darf in einer Sprache nur einmal vorkommen.' } })

    expect((editor.findAll('wa-button').find(button => button.text() === 'Label hinzufügen')!.element as unknown as { disabled: boolean }).disabled).toBe(true)
    expect(editor.text()).toContain('Höchstens 30 Labels.')
    expect(editor.text()).toContain('Jeder Name darf in einer Sprache nur einmal vorkommen.')
  })

  it('shows the key of a saved label read-only and the suggestion for a new one, with a message from the server', async () => {
    const added = { ...rowFromLabel({ names: [{ locale: 'DE', name: 'Dringend' }, { locale: 'EN', name: 'Urgent' }], color: 'RED', key: '' }), key: undefined }
    const { editor, updates } = await mountEditor([...rows(), added], { errors: { 'labels.2.key': 'Schon vergeben' } })
    const keys = editor.findAll('wa-input.label-row-key')

    expect(keys).toHaveLength(3)
    expect((keys[0]!.element as unknown as { readonly: boolean }).readonly).toBe(true)
    expect((keys[2]!.element as unknown as { value: string }).value).toBe('urgent')
    expect(keys[2]!.find('[data-form-error]').text()).toBe('Schon vergeben')

    ;(keys[2]!.element as unknown as { value: string }).value = 'high'
    await keys[2]!.trigger('input')
    expect(added.keyDraft).toBe('high')
    expect(updates).toBeDefined()
  })
})
