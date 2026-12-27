import { mountSuspended } from '@nuxt/test-utils/runtime'
import { beforeAll, describe, expect, it } from 'vitest'
import InfoHint from '~/components/InfoHint.vue'
import { iconLabel } from './support/names'

beforeAll(async () => {
  await useNuxtApp().$i18n.setLocale('de')
})

describe('InfoHint (Auftrag 152)', () => {
  // Opening, aria-expanded and the focus need the real elements: e2e/assistant-inputs.spec.ts.
  it('names the field on the button and ties the text to it', async () => {
    const hint = await mountSuspended(InfoHint, { props: { about: 'Projekt', text: 'Der Assistent ergänzt dieses Projekt.' } })
    const popover = hint.find('wa-popover')

    expect(iconLabel(hint)).toBe('Mehr zu: Projekt')
    expect(popover.text()).toBe('Der Assistent ergänzt dieses Projekt.')
    expect((popover.element as HTMLElement & { for?: string }).for ?? popover.attributes('for')).toBe(hint.find('wa-button').attributes('id'))
  })
})
