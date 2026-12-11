import { mountSuspended } from '@nuxt/test-utils/runtime'
import { beforeAll, describe, expect, it } from 'vitest'
import CommitField from '~/components/task/CommitField.vue'

/** Auftrag 87: the field «Commit» and its button «Ohne Commit». */
beforeAll(async () => {
  await useNuxtApp().$i18n.setLocale('de')
})

/** Vue sets what the web component knows as a property, otherwise as an attribute. */
function read(wrapper: { element: Element }, name: string): unknown {
  return (wrapper.element as unknown as Record<string, unknown>)[name] ?? wrapper.element.getAttribute(name)
}

describe('task commit field', () => {
  it('switches off capitals, autocorrect and spell check and writes like code', async () => {
    const field = await mountSuspended(CommitField, { props: { modelValue: '', canNone: true } })
    const input = field.find('wa-input')

    expect(read(input, 'autocapitalize')).toBe('off')
    // wa-input reads autocorrect as a switch: «off» is false.
    expect([false, 'off']).toContain(read(input, 'autocorrect'))
    expect(String(read(input, 'spellcheck'))).toBe('false')
    expect(input.classes()).toContain('commit-input')
  })

  it('offers «Ohne Commit» for a done task; it sets none and says so', async () => {
    const field = await mountSuspended(CommitField, { props: { modelValue: '', canNone: true } })
    const button = field.find('[data-commit-none]')

    expect(button.text()).toBe('Ohne Commit')
    expect(read(field.find('wa-input'), 'hint')).toContain('Ohne Commit')

    await button.trigger('click')

    expect(field.emitted('update:modelValue')?.at(-1)).toEqual(['none'])
    expect(field.emitted('change')?.at(-1)).toEqual(['none'])
  })

  it('has no button for a task that is not done', async () => {
    const field = await mountSuspended(CommitField, { props: { modelValue: '', canNone: false } })

    expect(field.find('[data-commit-none]').exists()).toBe(false)
    expect(read(field.find('wa-input'), 'hint')).not.toContain('Ohne Commit')
  })

  it('has no button once the value is none', async () => {
    const field = await mountSuspended(CommitField, { props: { modelValue: 'None', canNone: true } })

    expect(field.find('[data-commit-none]').exists()).toBe(false)
  })
})
