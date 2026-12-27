import { mockNuxtImport, mountSuspended } from '@nuxt/test-utils/runtime'
import { beforeAll, beforeEach, describe, expect, it, vi } from 'vitest'
import AgentList from '~/components/agent/List.vue'
import AgentRow from '~/components/agent/Row.vue'
import AgentTemplateCard from '~/components/agent/TemplateCard.vue'
import { installElementInternals } from './support/element-internals'
import { iconLabel } from './support/names'

/** The tab «Agenten» (Auftrag 78 A, C, docs/ux-agenten.md 6, 8): the list, the empty state, the template cards. */
const { copy } = vi.hoisted(() => ({ copy: vi.fn() }))

vi.mock('~/utils/share', async importOriginal => ({ ...(await importOriginal<object>()), copyToClipboard: copy }))
mockNuxtImport('useViewer', () => () => ({ can: () => true }))

installElementInternals()

const agent = (id: number, overrides: Record<string, unknown> = {}) => ({
  id: String(id),
  name: `Agent ${String.fromCharCode(64 + id)}`,
  identifier: `agent-${id}@agent.invalid`,
  slug: `agent-${id}`,
  isActive: true,
  hasProfile: true,
  roleLabel: 'Coder',
  defaultModel: 'opus',
  accessState: 'ACTIVE',
  lastActiveAt: null,
  template: { id: '1', name: 'Coder' },
  projects: [{ id: '1', name: 'Kundenportal' }, { id: '2', name: 'Website' }],
  apiTokens: [],
  user: { id: String(id), name: `Agent ${id}`, avatarUrl: null, isAgent: true },
  ...overrides
})
const template = (id: number, overrides: Record<string, unknown> = {}) => ({ id: String(id), key: 'coder', name: `Vorlage ${id}`, roleLabel: 'Coder', description: 'Setzt Aufträge in Code um. '.repeat(8), instructions: null, defaultModel: 'opus', isBuiltin: true, isModified: false, agentCount: 2, sort: id, ...overrides })

beforeAll(async () => {
  await useNuxtApp().$i18n.setLocale('de')
})

beforeEach(() => copy.mockReset().mockResolvedValue(undefined))

const mount = (agents: unknown[], templates: unknown[] = [template(1), template(2)]) => mountSuspended(AgentList, { props: { agents: agents as never, templates: templates as never } })

describe('agent list: rows', () => {
  it('shows name as a link, role and model, the projects with all names, and the state of the access', async () => {
    const list = await mount([agent(1)])
    const row = list.findComponent(AgentRow)

    expect(row.find('.agent-name').attributes('href')).toBe('/admin/agents/1')
    expect(row.find('.agent-details').text()).toBe('Coder · Opus')
    expect(row.find('.agent-projects').text()).toBe('Kundenportal · Website')
    expect(row.find('.agent-access').attributes('data-state')).toBe('active')
    expect(iconLabel(row.find('.agent-access'))).toBe('Zugang aktiv')
  })

  it('writes «ID» on the pill and puts the identifier in the tooltip and the aria-label only', async () => {
    const list = await mount([agent(1)])
    const pill = list.find('.agent-id')

    expect(pill.text()).toBe('ID')
    expect(pill.attributes('aria-label')).toBe('Kennung: agent-1@agent.invalid')
    expect(list.find('wa-tooltip').text()).toBe('Kennung: agent-1@agent.invalid')
    // The row itself writes only «ID»: the identifier is no text of the row.
    expect(list.find('.agent-main').text().replace(list.find('wa-tooltip').text(), '')).not.toContain('agent-1@agent.invalid')
  })

  it('copies the identifier when the pill is chosen', async () => {
    const list = await mount([agent(1)])

    await list.find('.agent-id').trigger('click')

    expect(copy).toHaveBeenCalledWith('agent-1@agent.invalid')
  })

  it('marks an agent without a persona', async () => {
    const list = await mount([agent(1, { hasProfile: false, roleLabel: null, defaultModel: null })])

    expect(list.findAll('wa-badge').map(badge => badge.text())).toContain('Ohne Persona')
  })

  it('says «Noch in keinem Projekt» and «noch nie aktiv» when there is nothing yet', async () => {
    const list = await mount([agent(1, { projects: [], accessState: 'NONE' })])

    expect(list.find('.agent-projects').text()).toBe('Noch in keinem Projekt')
    expect(list.find('.agent-active').text()).toBe('noch nie aktiv')
    expect(iconLabel(list.find('.agent-access'))).toBe('Zugang einrichten')
  })

  it('offers «Startbefehl kopieren» in the menu and copies the command', async () => {
    const list = await mount([agent(1)])
    const items = (list.findComponent(AgentRow).vm as unknown as { items: { label: string, onSelect?: () => void }[][] }).items.flat()

    expect(items.map(item => item.label)).toContain('Startbefehl kopieren')
    items.find(item => item.label === 'Startbefehl kopieren')!.onSelect!()
    expect(copy).toHaveBeenCalledWith('mollo-planer agent agent-1')
  })
})

describe('agent list: search, deactivated, button below', () => {
  it('has no search field with 6 agents and one with 7 (UX rule 7)', async () => {
    const six = await mount(Array.from({ length: 6 }, (_, index) => agent(index + 1)))
    const seven = await mount(Array.from({ length: 7 }, (_, index) => agent(index + 1)))

    expect(six.find('.agent-search').exists()).toBe(false)
    expect(seven.find('.agent-search').exists()).toBe(true)
  })

  it('filters by name from 7 agents and says when nothing matches', async () => {
    const list = await mount(Array.from({ length: 7 }, (_, index) => agent(index + 1)))

    ;(list.vm as unknown as { query: string }).query = 'agent-3'
    await vi.waitFor(() => expect(list.findAllComponents(AgentRow)).toHaveLength(1))
    ;(list.vm as unknown as { query: string }).query = 'zzz'
    await vi.waitFor(() => expect(list.text()).toContain('Keine Treffer.'))
  })

  it('puts the deactivated ones in a folded section with the count as a pill', async () => {
    const list = await mount([agent(1), agent(2, { isActive: false }), agent(3, { isActive: false })])
    const details = list.find('wa-details')

    expect(list.findAll('ul')[0]!.findAllComponents(AgentRow)).toHaveLength(1)
    expect(details.find('wa-badge').text()).toBe('2')
    expect(details.findAll('.agent-row')).toHaveLength(2)
    expect(details.find('.agent-row').attributes('data-quiet')).toBeDefined()
    expect(details.text()).toContain('Deaktiviert')
  })

  it('has «Agent anlegen» below the list, before the deactivated section, and asks the page to open the dialog', async () => {
    const list = await mount([agent(1), agent(2, { isActive: false })])
    const below = list.findAll('wa-button').find(button => button.text() === 'Agent anlegen')!

    await below.trigger('click')

    expect(list.emitted('create')).toEqual([[null]])
  })
})

describe('agent list: empty state', () => {
  it('leads with the text, then the card «Eigenen Agenten anlegen», then the templates', async () => {
    const list = await mount([])
    const text = list.text()

    expect(text.indexOf('Noch keine Agenten')).toBeLessThan(text.indexOf('Eigenen Agenten anlegen'))
    expect(text.indexOf('Eigenen Agenten anlegen')).toBeLessThan(text.indexOf('Oder aus einer Vorlage einen Agenten erstellen'))
    expect(text.indexOf('Oder aus einer Vorlage einen Agenten erstellen')).toBeLessThan(text.indexOf('Vorlage 1'))
    expect(list.find('wa-icon[name="robot"], .empty-state-icon').exists()).toBe(true)
    // The own card and one card per template: three ways, the own one first.
    expect(list.findAllComponents(AgentTemplateCard)).toHaveLength(3)
    expect(list.findAllComponents(AgentTemplateCard)[0]!.props('variant')).toBe('own')
  })

  it('creates without a template from the own card and with one from a template card', async () => {
    const list = await mount([])
    const cards = list.findAllComponents(AgentTemplateCard)

    cards[0]!.vm.$emit('use', null)
    cards[1]!.vm.$emit('use', template(1))

    expect(list.emitted('create')).toEqual([[null], [template(1)]])
  })
})

describe('template card', () => {
  it('shows the whole description and the badges «Mitgeliefert» and «Geändert»', async () => {
    const card = await mountSuspended(AgentTemplateCard, { props: { template: template(1, { isModified: true }) as never } })

    expect(card.find('.template-text').text()).toBe('Setzt Aufträge in Code um. '.repeat(8).trim())
    expect(card.findAll('wa-badge').map(badge => badge.text())).toEqual(['Mitgeliefert', 'Geändert'])
    expect(card.find('.template-meta').text()).toBe('Opus · 2 Agenten')
  })

  it('calls the own template «Eigene» and offers reset only for a changed shipped one, delete only for an own one', async () => {
    const items = async (props: Record<string, unknown>) => ((await mountSuspended(AgentTemplateCard, { props: { template: template(1, props) as never } })).vm as unknown as { items: { label: string }[][] }).items.flat().map(item => item.label)

    expect(await items({ isBuiltin: true, isModified: false })).toEqual(['Bearbeiten', 'Duplizieren'])
    expect(await items({ isBuiltin: true, isModified: true })).toContain('Auf Auslieferung zurücksetzen')
    expect(await items({ isBuiltin: true, isModified: true })).not.toContain('Löschen')
    expect(await items({ isBuiltin: false })).toContain('Löschen')
    expect(await items({ isBuiltin: false })).not.toContain('Auf Auslieferung zurücksetzen')
  })

  it('names the template in the label of the button «Agent anlegen»', async () => {
    const card = await mountSuspended(AgentTemplateCard, { props: { template: template(1, { name: 'Coder' }) as never } })
    const button = card.find('.template-use')

    expect(button.text()).toBe('Agent anlegen')
    expect(button.attributes('aria-label')).toBe('Agent aus Vorlage Coder anlegen')
  })
})
