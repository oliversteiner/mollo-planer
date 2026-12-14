import { mountSuspended } from '@nuxt/test-utils/runtime'
import { beforeAll, describe, expect, it } from 'vitest'
import CommitList from '~/components/task/CommitList.vue'

/** Auftrag 48: the commits of a task as a list, with adding and removing. */
beforeAll(async () => {
  await useNuxtApp().$i18n.setLocale('de')
})

const props = { commits: ['83258dd0aa11', '9c45cb9'], withoutCommit: false, editable: true, canNone: true }

describe('task commit list', () => {
  it('shows every commit as a short hash with the full one as title, each removable', async () => {
    const list = await mountSuspended(CommitList, { props })
    const items = list.findAll('.commit-item code')

    expect(items.map(item => item.text())).toEqual(['83258dd', '9c45cb9'])
    expect(items[0]!.attributes('title')).toBe('83258dd0aa11')

    await list.find('wa-button[aria-label="Commit 9c45cb9 entfernen"]').trigger('click')
    expect(list.emitted('remove')).toEqual([['9c45cb9']])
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
