import type { DOMWrapper } from '@vue/test-utils'

interface Searchable { findAll: (selector: string) => DOMWrapper<Element>[] }

/** The name of a wa-button with a symbol: the label of its wa-icon, which Web Awesome passes on (Auftrag 151, T1). */
export function iconLabel(button: Searchable): string | undefined {
  return button.findAll('wa-icon').map(icon => (icon.element as HTMLElement & { label?: string }).label).find(Boolean)
}

/** The buttons with a symbol whose name is the text or matches the expression. */
export function buttonsNamed(wrapper: Searchable, name: string | RegExp): DOMWrapper<Element>[] {
  return wrapper.findAll('wa-button').filter((button) => {
    const label = iconLabel(button)

    return typeof name === 'string' ? label === name : label !== undefined && name.test(label)
  })
}
