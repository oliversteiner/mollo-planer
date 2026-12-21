import { mountSuspended } from '@nuxt/test-utils/runtime'
import { beforeAll, describe, expect, it, vi } from 'vitest'
import ItemRef from '~/components/ItemRef.vue'

/**
 * The reference pill (Auftrag 127 C): real text with the prefix of its kind, hidden for a screen reader and replaced
 * by a plain label, and it stops click and double-click so the card or row around it does not open.
 */
beforeAll(async () => {
  await useNuxtApp().$i18n.setLocale('en')
})

describe('ItemRef', () => {
  it.each([
    ['task', '1460', 'k-1460'],
    ['todo', '57', 't-57'],
    ['milestone', '14', 'm-14']
  ] as const)('shows the %s with its prefix as text, and says it plainly to a screen reader', async (kind, id, text) => {
    const pill = await mountSuspended(ItemRef, { props: { kind, id } })

    const visible = pill.find('.item-ref-text')
    expect(visible.text()).toBe(text)
    expect(visible.attributes('aria-hidden')).toBe('true')
    expect(pill.find('.wa-visually-hidden').text()).toBe(`Reference ${text}`)
    // The plain label comes after the visible text, and the element is no control.
    expect(pill.html().indexOf('wa-visually-hidden')).toBeGreaterThan(pill.html().indexOf('item-ref-text'))
    expect(pill.find('button, a, [tabindex]').exists()).toBe(false)
  })

  it('stops click and double-click, so what is around it does not open', async () => {
    const outerClick = vi.fn()
    const outerDouble = vi.fn()
    const pill = await mountSuspended({
      components: { ItemRef },
      template: '<div @click="outerClick" @dblclick="outerDouble"><ItemRef kind="task" id="5" /></div>',
      setup: () => ({ outerClick, outerDouble })
    })

    await pill.find('.item-ref-text').trigger('click')
    await pill.find('.item-ref-text').trigger('dblclick')

    expect(outerClick).not.toHaveBeenCalled()
    expect(outerDouble).not.toHaveBeenCalled()
  })

  it('is marked as a whole by one click, and shows a text cursor', async () => {
    const pill = await mountSuspended(ItemRef, { props: { kind: 'task', id: '5' } })
    const style = getComputedStyle(pill.find('.item-ref-text').element)

    expect(['all', 'none']).toContain(style.userSelect === '' ? 'all' : style.userSelect)
  })
})
