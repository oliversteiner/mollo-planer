import type { MenuSection } from '../utils/menu'

/** The two menus of the shell: the sidebar and the one behind the name of the person. */
export type MenuName = 'main' | 'user'

/**
 * Runs once in the setup of the shell, so it may use queries; what it returns is read again whenever something in it
 * changes (live counts, a list from the database).
 */
export type MenuProvider = () => () => MenuSection[]

type MenuHolder = { $menuProviders?: Record<MenuName, MenuProvider[]> }

/** The registrations of this app instance. Functions, so no useState (it is for data). */
function providers(): Record<MenuName, MenuProvider[]> {
  const holder = useNuxtApp() as unknown as MenuHolder

  return holder.$menuProviders ??= { main: [], user: [] }
}

/** Registers a part of a menu, in a plugin of the app. */
export function registerMenu(name: MenuName, provider: MenuProvider): void {
  providers()[name].push(provider)
}

/** The sections of a menu for the person, in order. Only in the setup of a component. */
export function useMenu(name: MenuName, can: (right: string) => boolean) {
  const sources = providers()[name].map(provider => provider())

  return computed(() => visibleSections(sources.flatMap(source => source()), can))
}
