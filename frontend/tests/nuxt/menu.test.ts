import { mountSuspended } from '@nuxt/test-utils/runtime'
import { beforeAll, describe, expect, it } from 'vitest'
import { defineComponent, h, nextTick, ref } from 'vue'
import AppShell from '../../layers/core/app/components/AppShell.vue'

/** The shell with a menu of another app: nothing of the planner is needed to draw it (Auftrag 154 B). */
const members = ref<string[]>([])
const count = ref(0)
const ran: string[] = []

beforeAll(async () => {
  const app = useNuxtApp() as unknown as { $menuProviders?: unknown }
  app.$menuProviders = undefined
  await useNuxtApp().$i18n.setLocale('de')

  registerMenu('main', () => () => [{
    key: 'clubs', label: 'nav.projects', order: 20, look: 'list', empty: 'projects.none',
    entries: members.value.map(name => ({ key: name, text: name, to: `/clubs/${name}`, fallbackIcon: 'folder' }))
  }])
  registerMenu('main', () => () => [{
    key: 'main', label: 'nav.main', order: 10, look: 'plain',
    entries: [
      { key: 'home', label: 'nav.dashboard', icon: 'gauge-high', to: '/', exact: true },
      { key: 'ideas', label: 'nav.ideas', icon: 'lightbulb', to: '/ideas', count: count.value, countLabel: 'ideas.menuLabel' },
      { key: 'users', label: 'nav.users', icon: 'users', to: '/admin/users', right: 'USERS_MANAGE' }
    ]
  }])
  registerMenu('user', () => () => [{
    key: 'account', label: 'auth.userMenu', order: 10, look: 'plain',
    entries: [{ key: 'logout', label: 'auth.logout', icon: 'right-from-bracket', run: () => { ran.push('logout') } }]
  }])
})

const shell = (rights: string[], account: string | null = 'person@example.ch') => mountSuspended(defineComponent({
  render: () => h(AppShell, { can: (right: string) => rights.includes(right), account }, { default: () => 'Seite' })
}), { route: '/login' })

describe('AppShell', () => {
  it('draws the registered sections in order, with the rights of the person', async () => {
    const member = await shell([])
    expect(member.findAll('.app-navigation a').map(link => link.text())).toEqual(['Dashboard', 'Ideen'])

    const admin = await shell(['USERS_MANAGE'])
    expect(admin.findAll('.app-navigation a').map(link => link.text())).toEqual(['Dashboard', 'Ideen', 'Benutzer'])
  })

  it('follows a dynamic section and a count', async () => {
    const page = await shell([])
    expect(page.find('.sidebar-empty').exists()).toBe(true)
    expect(page.find('wa-badge').exists()).toBe(false)

    members.value = ['Chor', 'Turnen']
    count.value = 2
    await nextTick()

    expect(page.findAll('.sidebar-list a').map(link => [link.text(), link.attributes('href')])).toEqual([['Chor', '/clubs/Chor'], ['Turnen', '/clubs/Turnen']])
    expect(page.find('.sidebar-empty').exists()).toBe(false)
    expect(page.find('wa-badge').text()).toBe('2')
    expect(page.find('a[href="/ideas"]').attributes('aria-label')).toContain('2')
  })

  it('runs the action of an entry of the user menu, and has no user menu without a person', async () => {
    const page = await shell([])
    page.find('wa-dropdown').element.dispatchEvent(new CustomEvent('wa-select', { detail: { item: { value: 'logout' } } }))
    expect(ran).toEqual(['logout'])

    expect((await shell([], null)).find('wa-dropdown').exists()).toBe(false)
  })
})
