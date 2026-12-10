import { mountSuspended } from '@nuxt/test-utils/runtime'
import { beforeAll, describe, expect, it } from 'vitest'
import LaunchSteps from '~/components/agent/LaunchSteps.vue'
import { installElementInternals } from './support/element-internals'

/** The tab «Agent einsetzen» with the command line tool there (Auftrag 79): the steps, no more «folgt». */
installElementInternals()

const agent = { id: '1', name: 'Bob', identifier: 'bob@agent.invalid', slug: 'bob', isActive: true, roleLabel: 'Coder', template: { id: '1', name: 'Coder' } }

beforeAll(async () => {
  await useNuxtApp().$i18n.setLocale('de')
})

describe('Agent einsetzen (Auftrag 79)', () => {
  it('shows the five steps with commands for the address of the Planer itself', async () => {
    const steps = await mountSuspended(LaunchSteps, { props: { agents: [agent] as never } })
    const commands = steps.findAll('.launch-command code').map(code => code.text())
    const origin = useRequestURL().origin

    expect(steps.findAll('.launch-step')).toHaveLength(5)
    expect(commands).toContain(`npm i -g ${origin}/cli/mollo-planer.tgz`)
    expect(commands).toContain(`mollo-planer login ${origin}`)
    expect(commands).toContain('mollo-planer agent setup bob')
    expect(steps.text()).not.toContain('folgt mit der nächsten Version')
  })

  it('without an agent: install and sign in, then the way to create one', async () => {
    const steps = await mountSuspended(LaunchSteps, { props: { agents: [] } })

    expect(steps.findAll('.launch-step')).toHaveLength(3)
    expect(steps.text()).toContain('Lege zuerst einen Agenten an.')
  })
})
