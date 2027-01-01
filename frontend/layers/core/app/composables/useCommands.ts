import type { Ref } from 'vue'
import { COMMAND_GROUPS, type Command, type CommandGroup } from '../utils/commands'

/**
 * Entries that are there on every page (the pages of the app, its lists). Runs once in the setup of the palette, so it may
 * use queries; what it returns is read again whenever something in it changes.
 */
export type CommandProvider = () => () => Command[]

/** What the palette shows for a text the app looks up itself, for example a reference like «k-1460». */
export interface CommandSearch {
  /** Stand on top, in the group `hit`. */
  hits: Ref<Command[]>
  /** Sentences about what was asked for and is not there. */
  missing: Ref<string[]>
  /** The text is one to look up. */
  recognised: Ref<boolean>
  /** Asked long enough to say so. */
  waiting: Ref<boolean>
  /** The answer for the current text is in. */
  answered: Ref<boolean>
}

export type CommandSearchProvider = (query: Ref<string>) => CommandSearch

interface CommandRegistry {
  providers: CommandProvider[]
  groups: CommandGroup[]
  search: CommandSearchProvider | null
}

/** The registrations of this app instance. Functions, so no useState (it is for data). */
function registrations(): CommandRegistry {
  const holder = useNuxtApp() as unknown as { $commandRegistry?: CommandRegistry }

  return holder.$commandRegistry ??= { providers: [], groups: [...COMMAND_GROUPS], search: null }
}

/** Registers entries for every page, in a plugin of the app. */
export function registerCommands(provider: CommandProvider): void {
  registrations().providers.push(provider)
}

/** Registers a further heading of the palette. */
export function registerCommandGroup(group: CommandGroup): void {
  const registry = registrations()

  registry.groups = [...registry.groups.filter(entry => entry.key !== group.key), group].sort((a, b) => a.order - b.order)
}

/** Registers the search of the app behind the text field; there is one. */
export function registerCommandSearch(provider: CommandSearchProvider): void {
  registrations().search = provider
}

/** What the app has registered. Only in the setup of a component. */
export function useRegisteredCommands(query: Ref<string>) {
  const { providers, groups, search } = registrations()
  const sources = providers.map(provider => provider())
  const none: CommandSearch = { hits: ref([]), missing: ref([]), recognised: ref(false), waiting: ref(false), answered: ref(false) }

  return { commands: computed(() => sources.flatMap(source => source())), groups, search: search?.(query) ?? none }
}

/**
 * The actions of the page in the command palette (docs/zen-modus.md §4.4). A page calls this once; the entries are
 * there while the page is and leave with it. Entries without the right are filtered by the palette.
 */
export function useCommands(commands: Command[] | (() => Command[])): void {
  const registry = useState<{ owner: number, commands: Command[] }[]>('commands', () => [])
  const owner = getCurrentInstance()?.uid ?? Math.random()

  // Only the list is a source; writing the registry in the callback must not trigger this watcher again.
  watch(() => (typeof commands === 'function' ? commands() : commands), (list) => {
    registry.value = [...registry.value.filter(entry => entry.owner !== owner), { owner, commands: list }]
  }, { immediate: true })

  onBeforeUnmount(() => {
    registry.value = registry.value.filter(entry => entry.owner !== owner)
  })
}

/** Everything the pages have registered. */
export function usePageCommands() {
  const registry = useState<{ owner: number, commands: Command[] }[]>('commands', () => [])

  return computed(() => registry.value.flatMap(entry => entry.commands))
}

/** Open state of the mood drawer (docs/zen-modus.md §4.6). */
export function useMoodDrawer() {
  const open = useState<boolean>('mood-drawer', () => false)

  return {
    open,
    show: () => {
      open.value = true
    }
  }
}

/** Open state of the palette, shared by the shortcut, the zen frame and the palette itself. */
export function useCommandPalette() {
  const open = useState<boolean>('command-palette', () => false)

  return {
    open,
    show: () => {
      open.value = true
    },
    hide: () => {
      open.value = false
    }
  }
}
