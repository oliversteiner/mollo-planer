import { mountSuspended } from '@nuxt/test-utils/runtime'
import { ref } from 'vue'
import { afterAll, beforeAll, beforeEach, describe, expect, it, vi } from 'vitest'
import ProjectFolderManager from '~/components/ProjectFolderManager.vue'
import SidebarProjectList from '~/components/SidebarProjectList.vue'

const mutate = vi.fn(async () => ({ data: {} }))

vi.mock('@vue/apollo-composable', () => ({
  useQuery: () => ({
    result: ref({
      projects: [
        { id: '1', name: 'Website', icon: null, folderId: '5' },
        { id: '2', name: 'Sommerfest', icon: null, folderId: null },
        { id: '3', name: 'Jubiläum', icon: null, folderId: '5' }
      ],
      archivedProjects: [{ id: '4', name: 'Altes', icon: null }],
      projectFolders: [{ id: '6', name: 'Leer', icon: null }, { id: '5', name: 'Kunden', icon: 'briefcase' }]
    }),
    loading: ref(false)
  }),
  useMutation: () => ({ mutate })
}))

/** happy-dom has no form internals; the buttons of Web Awesome ask for them (as in role-form.test.ts). */
const prototype = HTMLElement.prototype as unknown as { attachInternals?: () => unknown }
const original = prototype.attachInternals

afterAll(() => {
  prototype.attachInternals = original
})

beforeAll(async () => {
  prototype.attachInternals = function () {
    return original?.call(this) ?? { form: null, states: new Set(), setFormValue() {}, setValidity() {}, checkValidity: () => true, reportValidity: () => true, validity: { valid: true }, validationMessage: '', labels: [] }
  }
  await useNuxtApp().$i18n.setLocale('de')
})

beforeEach(() => {
  localStorage.clear()
  mutate.mockClear()
})

const rows = (list: { findAll: (selector: string) => { text: () => string }[] }) => list.findAll('[data-sidebar-name]').map(name => name.text())

describe('the folders of the sidebar', () => {
  it('lists the projects without a folder first, then the folders in their order, the archive closed at the end', async () => {
    const list = await mountSuspended(SidebarProjectList)

    expect(rows(list)).toEqual(['Sommerfest', 'Leer', 'Kunden', 'Jubiläum', 'Website', 'Archiv'])
    expect(list.text()).toContain('Noch keine Projekte')
    expect(list.findAll('button').map(button => button.attributes('aria-expanded'))).toEqual(['true', 'true', 'false'])
  })

  it('closes a folder, says how many projects are in it and remembers it', async () => {
    const list = await mountSuspended(SidebarProjectList)
    await list.find('#sidebar-folder-5').trigger('click')

    expect(rows(list)).not.toContain('Website')
    expect(list.find('#sidebar-folder-5').text()).toContain(', 2 Projekte')

    const again = await mountSuspended(SidebarProjectList)
    expect(again.find('#sidebar-folder-5').attributes('aria-expanded')).toBe('false')
  })

  it('opens and closes with the arrow keys', async () => {
    const list = await mountSuspended(SidebarProjectList, { attachTo: document.body })
    const folder = list.find('#sidebar-folder-5')

    await folder.trigger('keydown', { key: 'ArrowLeft' })
    expect(folder.attributes('aria-expanded')).toBe('false')
    await folder.trigger('keydown', { key: 'ArrowRight' })
    expect(folder.attributes('aria-expanded')).toBe('true')
    await folder.trigger('keydown', { key: 'ArrowRight' })
    expect(document.activeElement?.id).toBe('sidebar-project-3')
    await list.find('#sidebar-project-3').trigger('keydown', { key: 'ArrowLeft' })
    expect(document.activeElement?.id).toBe('sidebar-folder-5')
    list.unmount()
  })

  it('offers no folder for an archived project', async () => {
    const list = await mountSuspended(SidebarProjectList)
    await list.find('#sidebar-folder-archive').trigger('click')

    expect(list.find('#sidebar-project-4').exists()).toBe(true)
    expect(list.find('li:has(#sidebar-project-4) wa-dropdown').exists()).toBe(false)
    expect(list.find('li:has(#sidebar-project-2) wa-dropdown').exists()).toBe(true)
  })
})

describe('«Ordner verwalten»', () => {
  const open = () => mountSuspended(ProjectFolderManager, {
    props: { open: true, folders: [{ id: '6', name: 'Leer' }, { id: '5', name: 'Kunden', icon: 'briefcase' }], countOf: (id: string) => id === '5' ? 2 : 0 }
  })
  const button = (dialog: Awaited<ReturnType<typeof open>>, text: string) => dialog.findAll('wa-button').find(entry => entry.text() === text)

  it('only marks a folder for deleting and says what happens to its projects', async () => {
    const dialog = await open()
    expect(button(dialog, 'Speichern')).toBeUndefined()

    await dialog.findAll('[data-remove]')[1]!.trigger('click')
    expect(dialog.text()).toContain('«Kunden» wird beim Speichern gelöscht. Die 2 Projekte darin bleiben, ohne Ordner.')
    expect(mutate).not.toHaveBeenCalled()

    await button(dialog, 'Speichern')!.trigger('click')
    expect(mutate).toHaveBeenCalledWith({ folders: [{ id: '6', name: 'Leer', icon: null }], deleteIds: ['5'] })
  })

  it('takes a marked folder back: nothing is left to save', async () => {
    const dialog = await open()
    await dialog.findAll('[data-remove]')[1]!.trigger('click')
    await button(dialog, 'Behalten')!.trigger('click')

    expect(button(dialog, 'Speichern')).toBeUndefined()
    expect(button(dialog, 'Schliessen')).toBeDefined()
  })

  it('does not save a folder without a name', async () => {
    const dialog = await open()
    await button(dialog, 'Ordner anlegen')!.trigger('click')
    await button(dialog, 'Speichern')!.trigger('click')

    expect(mutate).not.toHaveBeenCalled()
    expect(dialog.text()).toContain('Gib einen Namen mit mindestens 2 Zeichen ein.')
  })
})
