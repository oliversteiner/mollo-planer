import { mockNuxtImport, mountSuspended } from '@nuxt/test-utils/runtime'
import { flushPromises } from '@vue/test-utils'
import { beforeAll, beforeEach, describe, expect, it, vi } from 'vitest'
import ProjectDetailsForm from '~/components/project/DetailsForm.vue'

/** Auftrag 120 A: the repository is a field of the project details; empty is sent as null, a wrong one shows the message. */
const { mutate } = vi.hoisted(() => ({ mutate: vi.fn() }))

mockNuxtImport('useProjectMutation', () => () => ({ mutate }))

beforeAll(async () => {
  await useNuxtApp().$i18n.setLocale('de')
})

beforeEach(() => {
  mutate.mockReset().mockResolvedValue({ data: { updateProject: { id: '1' } } })
})

const project = { id: '1', name: 'Sommerfest', description: null, icon: null, locale: 'DE' as const, repository: 'owner/name' }

type Form = Awaited<ReturnType<typeof mountSuspended>>

/** `name` is a property of the element as Vue sets it, not an attribute. */
const fieldOf = (form: Form) => form.findAll('wa-input').find((input: { element: Element }) => (input.element as unknown as { name: string }).name === 'repository')!

async function write(form: Form, value: string) {
  const field = fieldOf(form)
  ;(field.element as HTMLInputElement).value = value
  await field.trigger('input')
}

describe('project details: repository', () => {
  it('shows the saved repository with its anchor', async () => {
    const form = await mountSuspended(ProjectDetailsForm, { props: { project } })
    const field = fieldOf(form)

    expect((field.element as HTMLInputElement).value).toBe('owner/name')
    expect(field.attributes('data-help')).toBe('project-settings.repository')
  })

  it('sends the trimmed value and tells the help (done event) after the answer', async () => {
    const done = vi.fn()
    window.addEventListener('help:done', done)
    const form = await mountSuspended(ProjectDetailsForm, { props: { project: { ...project, repository: null } } })

    await write(form, '  owner/other ')
    await form.find('form').trigger('submit')
    await flushPromises()

    expect(mutate.mock.calls[0]![0].input.repository).toBe('owner/other')
    expect(done).toHaveBeenCalledTimes(1)
    expect((done.mock.calls[0]![0] as CustomEvent).detail).toEqual({ id: 'project-settings.repository' })
    window.removeEventListener('help:done', done)
  })

  it('sends null when the field is emptied, and no done event', async () => {
    const done = vi.fn()
    window.addEventListener('help:done', done)
    const form = await mountSuspended(ProjectDetailsForm, { props: { project } })

    await write(form, '')
    await form.find('form').trigger('submit')
    await flushPromises()

    expect(mutate.mock.calls[0]![0].input.repository).toBeNull()
    expect(done).not.toHaveBeenCalled()
    window.removeEventListener('help:done', done)
  })
})
