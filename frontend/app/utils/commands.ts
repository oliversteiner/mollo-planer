import type { Command } from '#layers/core/app/utils/commands'
import { routeRight } from './route-rights'

interface PageEntry {
  id: string
  to: string
  label: string
  icon: string
}

/**
 * The pages of the app (the menu, docs/refactoring-m1-m3.md RF5): the right of each comes from route-rights.ts, so
 * the palette and the menu cannot disagree.
 */
export function pageCommands(t: (key: string) => string, go: (to: string) => void | Promise<void>): Command[] {
  const pages: PageEntry[] = [
    { id: 'page-dashboard', to: '/', label: t('nav.dashboard'), icon: 'gauge-high' },
    { id: 'page-my-tasks', to: '/my-tasks', label: t('nav.myTasks'), icon: 'list-check' },
    { id: 'page-assistant', to: '/assistant', label: t('nav.assistant'), icon: 'wand-magic-sparkles' },
    { id: 'page-ideas', to: '/ideas', label: t('nav.ideas'), icon: 'lightbulb' },
    { id: 'page-projects', to: '/projects', label: t('nav.projects'), icon: 'folder' },
    { id: 'page-trash', to: '/trash', label: t('nav.trash'), icon: 'trash-can' },
    { id: 'page-profile', to: '/profile', label: t('profile.title'), icon: 'user-gear' },
    { id: 'page-help', to: '/help', label: t('help.title'), icon: 'circle-question' },
    { id: 'page-templates', to: '/templates', label: t('nav.templates'), icon: 'copy' },
    { id: 'page-database', to: '/system/db', label: t('nav.database'), icon: 'database' },
    { id: 'page-status', to: '/system/status', label: t('nav.status'), icon: 'heart-pulse' },
    { id: 'page-version', to: '/system/version', label: t('nav.version'), icon: 'code-branch' },
    { id: 'page-users', to: '/admin/users', label: t('nav.users'), icon: 'users' },
    { id: 'page-agents', to: '/admin/agents', label: t('nav.agents'), icon: 'robot' },
    { id: 'page-roles', to: '/admin/roles', label: t('nav.roles'), icon: 'user-shield' },
    { id: 'page-settings', to: '/admin/settings', label: t('nav.appSettings'), icon: 'sliders' }
  ]

  return pages.map(page => ({
    id: page.id,
    label: page.label,
    icon: page.icon,
    right: routeRight(page.to),
    group: 'page' as const,
    run: () => go(page.to)
  }))
}

/** Signing out, from every page. */
export function accountCommands(t: (key: string) => string, logout: () => void | Promise<void>): Command[] {
  return [{ id: 'logout', label: t('auth.logout'), icon: 'right-from-bracket', group: 'action', run: () => logout() }]
}

/** Every project of the person, alphabetical. */
export function projectCommands(projects: readonly { id: string, name: string }[], go: (to: string) => void | Promise<void>): Command[] {
  return [...projects]
    .sort((a, b) => a.name.localeCompare(b.name))
    .map(project => ({ id: `project-${project.id}`, label: project.name, icon: 'folder', group: 'project', run: () => go(`/projects/${project.id}`) }))
}
