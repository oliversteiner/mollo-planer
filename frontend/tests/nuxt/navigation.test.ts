import { mountSuspended } from '@nuxt/test-utils/runtime'
import { ref } from 'vue'
import { beforeAll, describe, expect, it, vi } from 'vitest'
import ColorModeSwitch from '~/components/ColorModeSwitch.vue'
import FormSelect from '~/components/form/Select.vue'
import LocaleSwitch from '~/components/LocaleSwitch.vue'
import list from '../../../config/locales.json'
import NavList from '../../layers/core/app/components/NavList.vue'

vi.mock('@vue/apollo-composable', () => ({
  useQuery: () => ({
    result: ref({ projects: [{ id: '1', name: 'Website-Relaunch', icon: 'globe' }, { id: '2', name: 'Sommerfest', icon: null }], trash: [] }),
    loading: ref(false)
  })
}))

beforeAll(async () => {
  await useNuxtApp().$i18n.setLocale('de')
})

/** The tests are not signed in: the global middleware leaves them on the public login page. */
const items = [
  { label: 'Dashboard', icon: 'gauge-high', to: '/', exact: true },
  { label: 'Anmeldung', icon: 'right-to-bracket', to: '/login' }
]

describe('NavList', () => {
  it('lists the links with icon and name and marks the current page', async () => {
    const nav = await mountSuspended(NavList, { route: '/login', props: { items, label: 'Hauptnavigation' } })

    expect(nav.attributes('aria-label')).toBe('Hauptnavigation')
    expect(nav.findAll('a').map(link => link.text())).toEqual(['Dashboard', 'Anmeldung'])
    expect(nav.findAll('a wa-icon')).toHaveLength(2)

    const [dashboard, login] = nav.findAll('a')

    expect(login!.attributes('aria-current')).toBe('page')
    expect(login!.classes()).toContain('nav-link-active')
    expect(dashboard!.attributes('aria-current')).toBeUndefined()
    expect(dashboard!.classes()).not.toContain('nav-link-active')
  })

  it('counts sub pages as the current page, except for an exact link', async () => {
    const nav = await mountSuspended(NavList, {
      route: '/login',
      props: { items: [{ label: 'Alles', icon: 'folder', to: '/', exact: true }, { label: 'Hoch', icon: 'folder', to: '/login' }, { label: 'Andere', icon: 'folder', to: '/log' }] }
    })

    // "/" is exact, so it is not the page "/login"; "/log" is a different path, not a parent of "/login".
    expect(nav.findAll('a').map(link => link.attributes('aria-current'))).toEqual([undefined, 'page', undefined])
  })
})

describe('FormSelect with search', () => {
  it('becomes a combobox for long lists', async () => {
    const list = [{ label: 'A', value: 'a' }, { label: 'B', value: 'b' }]
    const plain = await mountSuspended(FormSelect, { props: { modelValue: 'a', items: list } })
    const searchable = await mountSuspended(FormSelect, { props: { modelValue: 'a', items: list, searchable: true } })

    expect(plain.element.tagName).toBe('WA-SELECT')
    expect(searchable.element.tagName).toBe('WA-COMBOBOX')
    expect(searchable.findAll('wa-option')).toHaveLength(2)
  })
})

describe('LocaleSwitch', () => {
  it('offers both languages and switches the interface language', async () => {
    const switcher = await mountSuspended(LocaleSwitch)

    expect(switcher.findAll('wa-option').map(option => option.text())).toEqual(['Deutsch', 'English'])

    const select = switcher.element as unknown as { value: string }
    select.value = 'en'
    switcher.element.dispatchEvent(new Event('change'))
    await vi.waitFor(() => expect(useNuxtApp().$i18n.locale.value).toBe('en'))

    await useNuxtApp().$i18n.setLocale('de')
  })

  it('does not offer a language of the list that has no texts yet', async () => {
    const switcher = await mountSuspended(LocaleSwitch)

    expect(list.locales.map(locale => locale.name)).toContain('Français')
    expect(switcher.text()).not.toContain('Français')
  })

  it('marks a language with gaps as beta, a stable one not', async () => {
    const { locales } = useNuxtApp().$i18n
    const german = locales.value[0]!
    const before = german.status
    german.status = 'beta'
    const switcher = await mountSuspended(LocaleSwitch)

    expect(switcher.findAll('.form-select-description').map(hint => hint.text())).toEqual(['Beta'])
    german.status = before
  })

  it('shows the English text where a translation has none, never the key', async () => {
    const { $i18n } = useNuxtApp()
    $i18n.mergeLocaleMessage('en', { onlyInEnglish: 'Only in English' })
    await $i18n.setLocale('de')

    expect($i18n.t('onlyInEnglish')).toBe('Only in English')
  })
})

describe('ColorModeSwitch', () => {
  it('toggles between light and dark', async () => {
    const { preference, setPreference } = useColorScheme()
    setPreference('light')
    const button = await mountSuspended(ColorModeSwitch)

    await button.trigger('click')

    expect(preference.value).toBe('dark')
    expect(localStorage.getItem('color-mode')).toBe('dark')

    await button.trigger('click')

    expect(preference.value).toBe('light')
  })
})

describe('NavList on a sub page', () => {
  it('marks the link of the page above, but not an exact one', async () => {
    const nav = await mountSuspended(NavList, {
      route: '/login/anything',
      props: { items: [{ label: 'Alles', icon: 'folder', to: '/', exact: true }, { label: 'Anmeldung', icon: 'folder', to: '/login' }] }
    })

    expect(nav.findAll('a').map(link => link.attributes('aria-current'))).toEqual([undefined, 'page'])
  })
})

describe('the menu of the planner in the shell', () => {
  it('lists the projects alphabetically with their icon, a folder without one', async () => {
    const { default: DefaultLayout } = await import('~/layouts/default.vue')
    const { default: menu } = await import('~/plugins/menu')
    const app = useNuxtApp()
    // Without a server the start of the app stops at the API; the menu is registered here.
    Object.assign(app, { $menuProviders: undefined })
    await app.runWithContext(() => menu(app))
    const layout = await mountSuspended(DefaultLayout, { route: '/login' })
    const links = layout.findAll('.sidebar-list a')

    expect(links.map(link => link.text())).toEqual(['Sommerfest', 'Website-Relaunch'])
    expect(links.map(link => link.attributes('href'))).toEqual(['/projects/2', '/projects/1'])
    expect((links[0]!.find('wa-icon').element as unknown as { name: string }).name).toBe('folder')
    expect((links[1]!.find('wa-icon').element as unknown as { name: string }).name).toBe('globe')
  })
})

describe('ProjectTabs', () => {
  it('links the pages of the project, settings only when allowed', async () => {
    const { default: ProjectTabs } = await import('~/components/ProjectTabs.vue')
    const tabs = await mountSuspended(ProjectTabs, { props: { projectId: '7' } })

    expect(tabs.findAll('a').map(link => [link.text(), link.attributes('href')])).toEqual([
      ['Milestones', '/projects/7'],
      ['ToDo', '/projects/7/todos'],
      ['Tasks', '/projects/7/kanban'],
      ['Ideen', '/projects/7/ideas'],
      ['Dokumente', '/projects/7/documents'],
      ['Mitglieder', '/projects/7/members'],
      ['Statistik', '/projects/7/statistics']
    ])

    // The number of open ideas is a pill at «Ideas» (Auftrag 90).
    await tabs.setProps({ ideasCount: 3 })

    expect(tabs.findAll('a')[3]!.text()).toBe('Ideen, 3')

    await tabs.setProps({ withSettings: true })

    expect(tabs.findAll('a').at(-1)!.text()).toBe('Einstellungen')
    expect(tabs.findAll('a').at(-2)!.text()).toBe('Statistik')

    await tabs.setProps({ withTrash: true })

    expect(tabs.findAll('a').map(link => link.text()).slice(-3)).toEqual(['Statistik', 'Einstellungen', 'Papierkorb'])
  })
})
