import { mountSuspended } from '@nuxt/test-utils/runtime'
import { beforeAll, describe, expect, it } from 'vitest'
import LabelEditor from '~/components/label/Editor.vue'
import type { LabelRow } from '~/utils/labels'
import { rowFromLabel } from '~/utils/labels'
import { buttonsNamed } from './support/names'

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
  it('shows a field per language, none of them required', async () => {
    const { editor } = await mountEditor(rows())
    const inputs = editor.findAll('wa-input[data-locale]')

    expect(inputs).toHaveLength(4)
    const required = (locale: string) => inputs.filter(input => input.attributes('data-locale') === locale).map(input => (input.element as unknown as { required: boolean }).required)

    expect(required('DE')).toEqual([false, false])
    expect(required('EN')).toEqual([false, false])
  })

  const names = (editor: Awaited<ReturnType<typeof mountEditor>>['editor'], locale: string) => editor.findAll('wa-input[data-locale]').filter(input => input.attributes('data-locale') === locale)

  it('lists the messages of the server under the labels and marks their fields', async () => {
    const { editor } = await mountEditor(rows(), { errors: { 'labels.1.names.en': 'Doppelt', 'labels.0.names': 'Etwas' } })

    expect(editor.findAll('.label-problems li').map(item => item.text())).toEqual(['Label 2: Doppelt', 'Label 1: Etwas'])
    expect(names(editor, 'EN')[1]!.attributes('data-invalid')).toBeDefined()
    expect(names(editor, 'DE')[0]!.attributes('data-invalid')).toBeDefined()
    expect(names(editor, 'DE')[1]!.attributes('data-invalid')).toBeUndefined()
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

    await buttonsNamed(editor, '«Idee» nach oben')[0]!.trigger('click')
    expect(updates.at(-1)!.map(row => row.key)).toEqual(['idee', 'bug'])

    await buttonsNamed(editor, '«Fehler» entfernen')[0]!.trigger('click')
    expect(updates.at(-1)!.map(row => row.key)).toEqual(['idee'])
  })

  it('turns off capital letters, correction and spelling for a new key (Auftrag 153)', async () => {
    const { editor } = await mountEditor([{ ...rows()[0]!, key: undefined, keyDraft: 'neu' }])
    const field = editor.find('wa-input.label-row-key')
    const setting = (name: string) => String((field.element as unknown as Record<string, unknown>)[name] ?? field.attributes(name))

    // wa-input holds the last two as booleans and writes them as «off» and «false» on the inner field.
    expect(['autocapitalize', 'autocorrect', 'spellcheck'].map(setting)).toEqual(['off', 'false', 'false'])
  })

  it('marks every wrong key and both of a pair that stands twice, after an attempt to save', async () => {
    const added = (keyDraft: string, name = '') => ({ ...rowFromLabel({ key: '', names: name ? [{ locale: 'DE', name }] : [], color: 'RED' }), key: undefined, keyDraft })
    const { editor } = await mountEditor([...rows(), added('spons!'), added('????'), added('bug'), added('')])

    expect(editor.find('.label-problems').exists()).toBe(false)

    expect((editor.vm as unknown as { validate: () => boolean }).validate()).toBe(false)
    await editor.vm.$nextTick()

    expect(editor.findAll('.label-problems li')).toHaveLength(4)
    expect(editor.text()).toContain('Der Schlüssel «bug» steht doppelt in der Liste.')
    expect(editor.text()).toContain('Label 6: Gib einen Schlüssel oder einen Namen ein.')
    expect(editor.findAll('wa-input.label-row-key[data-invalid]')).toHaveLength(4)
    expect(editor.findAll('.label-row-key-fixed').map(key => key.text())).toEqual(['bug', 'idee'])
  })

  it('accepts a label that has only a key', async () => {
    const only = { ...rowFromLabel({ key: '', names: [], color: 'RED' }), key: undefined, keyDraft: 'solo' }
    const { editor } = await mountEditor([only])

    expect((editor.vm as unknown as { validate: () => boolean }).validate()).toBe(true)
  })

  it('stops adding at 30 labels and shows the message of the server for a row', async () => {
    const many = Array.from({ length: 30 }, (_, index) => rowFromLabel({ key: `l${index}`, names: [{ locale: 'DE', name: `L${index}` }], color: 'GRAY' }))
    const { editor } = await mountEditor(many, { errors: { 'labels.1.names': 'Jeder Name darf in einer Sprache nur einmal vorkommen.' } })

    expect((editor.findAll('wa-button').find(button => button.text() === 'Label hinzufügen')!.element as unknown as { disabled: boolean }).disabled).toBe(true)
    expect(editor.text()).toContain('Höchstens 30 Labels.')
    expect(editor.text()).toContain('Jeder Name darf in einer Sprache nur einmal vorkommen.')
  })

  it('shows the key of a saved label as text and the suggestion for a new one, with a message from the server', async () => {
    const added = { ...rowFromLabel({ names: [{ locale: 'DE', name: 'Dringend' }, { locale: 'EN', name: 'Urgent' }], color: 'RED', key: '' }), key: undefined }
    const { editor, updates } = await mountEditor([...rows(), added], { errors: { 'labels.2.key': 'Schon vergeben' } })
    const keys = editor.findAll('wa-input.label-row-key')

    expect(editor.findAll('.label-row-key-fixed')).toHaveLength(2)
    expect(keys).toHaveLength(1)
    expect((keys[0]!.element as unknown as { value: string }).value).toBe('urgent')
    expect(keys[0]!.attributes('data-invalid')).toBeDefined()
    expect(editor.find('.label-problems').text()).toContain('Label 3: Schon vergeben')

    ;(keys[0]!.element as unknown as { value: string }).value = 'high'
    await keys[0]!.trigger('input')
    expect(added.keyDraft).toBe('high')
    expect(updates).toBeDefined()
  })
})
