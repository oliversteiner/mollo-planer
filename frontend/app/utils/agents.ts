/**
 * Helpers of the page «Agenten» (Auftrag 78, docs/ux-agenten.md). No state, no network: what the components decide on.
 */
import type { AgentAccessState } from './agent-access'

/**
 * The launch command (`mollo-planer agent`) is made by Auftrag 79. Until it is merged, the tab «Agent einsetzen» says
 * that it follows instead of showing commands that do not work yet (Auftrag 78 D). 79 sets this to true, in this one
 * place.
 */
export const AGENT_LAUNCH_AVAILABLE = false

/** The list needs a search field from this many agents (UX rule 7: below, a search would bring nothing). */
export const SEARCH_FROM = 7

/** The identifiers of the four tabs; `launch` stays the technical key although the tab says «Agent einsetzen». */
export const AGENT_TABS = ['agents', 'templates', 'rules', 'launch'] as const
export type AgentTab = typeof AGENT_TABS[number]

export function parseAgentTab(value: unknown): AgentTab {
  return AGENT_TABS.find(tab => tab === value) ?? 'agents'
}

/** `NONE` → `none`: the enum of the schema as the key the texts and colours use. */
export function accessStateOf(state: string): AgentAccessState {
  return state.toLowerCase() as AgentAccessState
}

/** The colour (a `wa-*` variant) and the icon of the key button per state of the access. */
export const ACCESS_VARIANT: Record<AgentAccessState, 'neutral' | 'success' | 'warning' | 'danger'> = {
  none: 'neutral',
  active: 'success',
  expiring: 'warning',
  expired: 'danger'
}

export function launchCommand(slug: string): string {
  return `mollo-planer agent ${slug}`
}

export interface LaunchCommands {
  install: string
  login: string
  setup: string
  start: string
  startMenu: string
  alias: string
}

/** The commands of the five steps; the address is the one of this installation (never fixed in the code). */
export function launchCommands(apiBase: string, slug: string): LaunchCommands {
  const base = apiBase.replace(/\/$/, '')

  return {
    install: `npm i -g ${base}/cli/mollo-planer.tgz`,
    login: `mollo-planer login ${base}`,
    setup: `mollo-planer agent setup ${slug}`,
    start: launchCommand(slug),
    startMenu: 'mollo-planer agent',
    alias: 'mollo-planer agent --alias'
  }
}

interface Pickable {
  id: string
  name: string
  slug: string
  roleLabel?: string | null
  template?: { name: string } | null
}

/**
 * The entry of an agent in the choice of «Agent einsetzen»: «Bob (Coder)» (template, otherwise the role, otherwise
 * only the name). Two agents with the same text get their slug behind it (docs/ux-agenten.md 10.3).
 */
export function pickLabels(agents: readonly Pickable[], format: (kind: 'pick' | 'duplicate', values: { name: string, role: string, slug: string }) => string): { value: string, label: string }[] {
  const texts = agents.map((agent) => {
    const role = agent.template?.name || agent.roleLabel || ''

    return role ? format('pick', { name: agent.name, role, slug: agent.slug }) : agent.name
  })

  return agents.map((agent, index) => {
    const text = texts[index]!
    const same = texts.filter(other => other === text).length > 1
    const role = agent.template?.name || agent.roleLabel || ''

    return { value: agent.id, label: same ? format('duplicate', { name: agent.name, role, slug: agent.slug }) : text }
  })
}

export interface ProjectChange {
  add: string[]
  remove: string[]
}

/** What differs between the projects an agent is in and the ones ticked. */
export function projectChanges(original: readonly string[], selected: readonly string[]): ProjectChange {
  const before = new Set(original)
  const after = new Set(selected)

  return {
    add: selected.filter(id => !before.has(id)),
    remove: original.filter(id => !after.has(id))
  }
}

/** Compact «vor 2 Std.» / «2 hr. ago» for the time of the last use. */
export function relativeTime(value: string, language: string, now: Date = new Date()): string {
  const seconds = Math.round((new Date(value).getTime() - now.getTime()) / 1000)
  const format = new Intl.RelativeTimeFormat(language, { numeric: 'auto', style: 'short' })
  const units: [Intl.RelativeTimeFormatUnit, number][] = [['year', 31536000], ['month', 2592000], ['day', 86400], ['hour', 3600], ['minute', 60]]

  for (const [unit, size] of units) {
    if (Math.abs(seconds) >= size) {
      return format.format(Math.round(seconds / size), unit)
    }
  }

  return format.format(0, 'second')
}

/** Whether a row matches the words of the search (name, identifier, role and project names). */
export function matchesAgent(agent: { name: string, identifier: string, roleLabel?: string | null, projects: readonly { name: string }[] }, query: string): boolean {
  const words = query.toLocaleLowerCase().split(/\s+/).filter(Boolean)
  const haystack = [agent.name, agent.identifier, agent.roleLabel ?? '', ...agent.projects.map(project => project.name)].join(' ').toLocaleLowerCase()

  return words.every(word => haystack.includes(word))
}

/** «sonnet» → «Sonnet»: the name of a model for display. The value for the CLI stays lower case. */
export function modelName(model: string | null | undefined): string {
  return model ? model.charAt(0).toLocaleUpperCase() + model.slice(1) : ''
}

/** The first sentence of a text (up to the first full stop followed by a space), for a one-line description. */
export function firstSentence(text: string | null | undefined): string {
  const value = (text ?? '').trim()
  const end = value.search(/[.!?](\s|$)/)

  return end === -1 ? value : value.slice(0, end + 1)
}
