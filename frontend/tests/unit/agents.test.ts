import { describe, expect, it } from 'vitest'
import { accessStateOf, launchCommand, launchCommands, firstSentence, matchesAgent, modelName, parseAgentTab, pickLabels, projectChanges, relativeTime, SEARCH_FROM } from '../../app/utils/agents'

const format = (kind: 'pick' | 'duplicate', values: { name: string, role: string, slug: string }) =>
  kind === 'pick' ? `${values.name} (${values.role})` : `${values.name} (${values.role}) · ${values.slug}`

describe('tabs of the page «Agenten»', () => {
  it('knows the four tabs and falls back to the list', () => {
    expect(['agents', 'templates', 'rules', 'launch'].map(parseAgentTab)).toEqual(['agents', 'templates', 'rules', 'launch'])
    expect(parseAgentTab('nothing')).toBe('agents')
    expect(parseAgentTab(undefined)).toBe('agents')
  })

  it('shows a search only from seven agents (UX rule 7)', () => {
    expect(SEARCH_FROM).toBe(7)
  })
})

describe('commands of «Agent einsetzen»', () => {
  it('builds every command from the address of this installation, never a fixed one', () => {
    const commands = launchCommands('https://planer.example.test/', 'bob-2')

    expect(commands.install).toBe('npm i -g https://planer.example.test/cli/mollo-planer.tgz')
    expect(commands.login).toBe('mollo-planer login https://planer.example.test')
    expect(commands.setup).toBe('mollo-planer agent setup bob-2')
    expect(commands.start).toBe('mollo-planer agent bob-2')
    expect(commands.startMenu).toBe('mollo-planer agent')
    expect(commands.alias).toBe('mollo-planer agent --alias')
    expect(launchCommand('bob')).toBe('mollo-planer agent bob')
  })
})

describe('the choice of the agent in step 3', () => {
  const agent = (id: string, name: string, slug: string, template: string | null, roleLabel: string | null = null) => ({ id, name, slug, roleLabel, template: template ? { name: template } : null })

  it('names the template, otherwise the role, otherwise only the name', () => {
    const labels = pickLabels([agent('1', 'Bob', 'bob', 'Coder'), agent('2', 'Kim', 'kim', null, 'Doku'), agent('3', 'Lea', 'lea', null)], format)

    expect(labels.map(entry => entry.label)).toEqual(['Bob (Coder)', 'Kim (Doku)', 'Lea'])
  })

  it('adds the identifier part to entries with the same text', () => {
    const labels = pickLabels([agent('1', 'Bob', 'bob', 'Coder'), agent('2', 'Bob', 'bob-2', 'Coder'), agent('3', 'Ada', 'ada', 'Coder')], format)

    expect(labels.map(entry => entry.label)).toEqual(['Bob (Coder) · bob', 'Bob (Coder) · bob-2', 'Ada (Coder)'])
  })
})

describe('changes of the projects of an agent', () => {
  it('finds what is added and what is removed', () => {
    expect(projectChanges(['1', '2'], ['2', '3'])).toEqual({ add: ['3'], remove: ['1'] })
    expect(projectChanges(['1'], ['1'])).toEqual({ add: [], remove: [] })
  })
})

describe('list of agents', () => {
  const agent = { name: 'Bob', identifier: 'bob@agent.invalid', roleLabel: 'Coder', projects: [{ name: 'Kundenportal' }] }

  it('searches name, identifier, role and project names', () => {
    expect(matchesAgent(agent, 'bob')).toBe(true)
    expect(matchesAgent(agent, 'coder portal')).toBe(true)
    expect(matchesAgent(agent, 'agent.invalid')).toBe(true)
    expect(matchesAgent(agent, 'kim')).toBe(false)
  })

  it('writes the state of the access in lower case', () => {
    expect(accessStateOf('EXPIRING')).toBe('expiring')
  })

  it('says how long ago an access was used', () => {
    const now = new Date('2026-12-09T12:00:00Z')

    expect(relativeTime('2026-12-09T10:00:00Z', 'de-CH', now)).toMatch(/2/)
    expect(relativeTime('2026-12-08T12:00:00Z', 'en', now)).toMatch(/yesterday|1 day/)
  })
})

describe('modelName', () => {
  it('shows a model with a capital letter and keeps the empty case empty', () => {
    expect(modelName('sonnet')).toBe('Sonnet')
    expect(modelName('haiku')).toBe('Haiku')
    expect(modelName(null)).toBe('')
  })
})

describe('firstSentence', () => {
  it('cuts at the first full stop and keeps a text without one', () => {
    expect(firstSentence('Plant das Projekt. Prüft und beurteilt.')).toBe('Plant das Projekt.')
    expect(firstSentence('Ohne Punkt')).toBe('Ohne Punkt')
    expect(firstSentence(null)).toBe('')
  })
})
