import { mountSuspended } from '@nuxt/test-utils/runtime'
import { beforeAll, describe, expect, it } from 'vitest'
import CommitList from '~/components/task/CommitList.vue'

/** Auftrag 48: the commits of a task as a list, with adding and removing. */
beforeAll(async () => {
  await useNuxtApp().$i18n.setLocale('de')
})

const props = { commits: ['83258dd0aa11', '9c45cb9'], withoutCommit: false, editable: true, canNone: true }

describe('task commit list', () => {
  it('shows one commit per line with the short hash, the full one as title, and no link on the hash', async () => {
    const list = await mountSuspended(CommitList, { props })
    const items = list.findAll('.commit-item code')

    expect(list.findAll('.commit-item')).toHaveLength(2)
    expect(items.map(item => item.text())).toEqual(['83258dd', '9c45cb9'])
    expect(items[0]!.attributes('title')).toBe('83258dd0aa11')
    expect(list.find('code a').exists()).toBe(false)
    // Without a repository there is no link button.
    expect(list.find('wa-button[aria-label$="auf GitHub öffnen"]').exists()).toBe(false)
  })

  it('has a button that opens the commit on GitHub, in a new tab, when the project has a repository', async () => {
    const list = await mountSuspended(CommitList, { props: { ...props, repository: 'owner/name' } })
    const link = list.find('wa-button[aria-label="Commit 9c45cb9 auf GitHub öffnen"]')

    // Web Awesome takes these as properties of the element.
    const element = link.element as unknown as { href: string, target: string, rel: string }
    expect(element.href).toBe('https://github.com/owner/name/commit/9c45cb9')
    expect(element.target).toBe('_blank')
    expect(element.rel).toBe('noopener noreferrer')
    expect((link.element as HTMLElement).title).toBe('Auf GitHub öffnen')
  })

  it('asks in the same line before removing, and Escape or Abbrechen leaves the commit', async () => {
    const list = await mountSuspended(CommitList, { props })

    await list.find('wa-button[data-remove="9c45cb9"]').trigger('click')
    expect(list.text()).toContain('Commit entfernen?')
    expect(list.emitted('remove')).toBeUndefined()
    expect(list.findAll('.commit-item')).toHaveLength(2)

    await list.findAll('.commit-item')[1]!.trigger('keydown', { key: 'Escape' })
    expect(list.text()).not.toContain('Commit entfernen?')
    expect(list.emitted('remove')).toBeUndefined()

    await list.find('wa-button[data-remove="9c45cb9"]').trigger('click')
    await list.find('wa-button[data-confirm-yes]').trigger('click')
    expect(list.emitted('remove')).toEqual([['9c45cb9']])
  })

  it('asks the same way for «Ohne Commit»', async () => {
    const list = await mountSuspended(CommitList, { props: { ...props, commits: [], withoutCommit: true } })

    await list.find('wa-button[data-remove="none"]').trigger('click')
    await list.find('wa-button[data-confirm-yes]').trigger('click')
    expect(list.emitted('remove')).toEqual([['none']])
  })

  it('says so at the field and keeps what is typed when the hash is in the list already (also in its long form)', async () => {
    const list = await mountSuspended(CommitList, { props })
    const input = list.find('wa-input')

    for (const value of ['9c45cb9', '83258dd0aa11ffee']) {
      ;(input.element as unknown as HTMLInputElement).value = value
      await input.trigger('input')
      await input.trigger('change')
      expect(list.text()).toContain('Dieser Commit ist schon angefügt.')
    }

    expect(list.emitted('add')).toBeUndefined()
    expect(list.findComponent({ name: 'TaskCommitField' }).props('modelValue')).toBe('83258dd0aa11ffee')
  })

  it('adds what is typed when the field is left and offers «Ohne Commit» only without hashes', async () => {
    const list = await mountSuspended(CommitList, { props })
    expect(list.find('[data-commit-none]').exists()).toBe(false)

    const input = list.find('wa-input')
    ;(input.element as unknown as HTMLInputElement).value = ' abc1234 '
    await input.trigger('input')
    await input.trigger('change')
    expect(list.emitted('add')).toEqual([['abc1234']])
    // The typed hash stays until the list took it (a refused one can be corrected).
    expect(list.findComponent({ name: 'TaskCommitField' }).props('modelValue')).toBe(' abc1234 ')
    await list.setProps({ commits: [...props.commits, 'abc1234'] })
    expect(list.findComponent({ name: 'TaskCommitField' }).props('modelValue')).toBe('')

    const empty = await mountSuspended(CommitList, { props: { ...props, commits: [] } })
    expect(empty.find('[data-commit-none]').exists()).toBe(true)
  })

  it('shows «Ohne Commit» alone, and only the list without the right to edit', async () => {
    const list = await mountSuspended(CommitList, { props: { ...props, commits: [], withoutCommit: true, editable: false } })

    expect(list.find('.commit-item').text()).toBe('Ohne Commit')
    expect(list.find('wa-button').exists()).toBe(false)
    expect(list.find('wa-input').exists()).toBe(false)
  })
})
