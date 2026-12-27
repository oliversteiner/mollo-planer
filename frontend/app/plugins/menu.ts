import { useQuery } from '@vue/apollo-composable'
import { proposalsForMeQuery } from '~/graphql/ideas'
import { sidebarProjectsQuery } from '~/graphql/projects'
import { trashQuery } from '~/graphql/trash'
import type { MenuEntry } from '#layers/core/app/utils/menu'

/**
 * The menus of the planner, registered with the shell of the kit (layers/core, useMenu; Auftrag 154 B). A new page gets its
 * entry here and its right in utils/route-rights.ts: the middleware and the menu read the same list.
 */
export default defineNuxtPlugin(() => {
  registerMenu('main', () => {
    const { can } = useViewer()

    /** Open proposals of agents for the viewer: the pill at «Ideen» (the Ideas page refetches it after adopting or discarding). */
    const { result: proposals } = useQuery(proposalsForMeQuery, null, { fetchPolicy: 'cache-and-network' })

    /** Deleted projects the viewer may bring back: „Papierkorb“ shows when there are some, or always with projects.manageAny. */
    const { result: deletedProjects } = useQuery(trashQuery, { projectId: null }, { fetchPolicy: 'cache-and-network' })

    return () => [
      {
        key: 'main',
        label: 'nav.main',
        order: 10,
        look: 'plain',
        entries: [
          page('dashboard', 'nav.dashboard', 'gauge-high', '/', { exact: true }),
          page('projects', 'nav.projects', 'folder-open', '/projects', { exact: true }),
          page('my-tasks', 'nav.myTasks', 'list-check', '/my-tasks'),
          page('assistant', 'nav.assistant', 'wand-magic-sparkles', '/assistant'),
          page('ideas', 'nav.ideas', 'lightbulb', '/ideas', { count: proposals.value?.me?.openProposalsForMe ?? 0, countLabel: 'ideas.menuLabel' })
        ]
      },
      /**
       * The section "Billing" (Auftrag 39), only with billing.manage. Offers and orders come later as further entries,
       * under /billing as well.
       */
      {
        key: 'billing',
        label: 'nav.billing',
        order: 30,
        look: 'folded',
        entries: [
          page('invoices', 'nav.invoices', 'file-invoice-dollar', '/billing/invoices'),
          page('billable', 'nav.billable', 'list-check', '/billing/billable'),
          page('customers', 'nav.customers', 'address-book', '/billing/customers'),
          page('billing-settings', 'nav.billingSettings', 'sliders', '/billing/settings')
        ]
      },
      /** The database documentation (admins), the status and the version (everyone), then administration. */
      {
        key: 'administration',
        label: 'nav.admin',
        order: 40,
        look: 'folded',
        entries: [
          page('database', 'nav.database', 'database', '/system/db'),
          page('status', 'nav.status', 'heart-pulse', '/system/status'),
          page('version', 'nav.version', 'code-branch', '/system/version'),
          page('users', 'nav.users', 'users', '/admin/users'),
          page('agents', 'nav.agents', 'robot', '/admin/agents'),
          page('roles', 'nav.roles', 'user-shield', '/admin/roles'),
          page('templates', 'nav.templates', 'copy', '/templates'),
          page('trash', 'nav.trash', 'trash-can', '/trash', { visible: () => can('PROJECTS_MANAGE_ANY') || (deletedProjects.value?.trash.length ?? 0) > 0 }),
          page('app-settings', 'nav.appSettings', 'sliders', '/admin/settings'),
          page('oauth-clients', 'nav.oauthClients', 'key', '/admin/oauth-clients')
        ]
      }
    ]
  })

  /** Every project of the viewer, alphabetical, with its icon; its pages are reached through the tabs below the page header. */
  registerMenu('main', () => {
    const { result, loading } = useQuery(sidebarProjectsQuery, null, { fetchPolicy: 'cache-and-network' })

    return () => [{
      key: 'projects',
      label: 'nav.projects',
      order: 20,
      look: 'list',
      entries: sortByName(result.value?.projects ?? [])
        .map(project => ({ key: `project-${project.id}`, text: project.name, icon: project.icon, fallbackIcon: 'folder', to: `/projects/${project.id}` })),
      empty: loading.value ? null : 'projects.none'
    }]
  })

  registerMenu('user', () => {
    const { logout } = useViewer()

    return () => [{
      key: 'account',
      label: 'auth.userMenu',
      order: 10,
      look: 'plain',
      entries: [
        page('profile', 'profile.title', 'user-gear', '/profile'),
        page('help', 'help.title', 'circle-question', '/help'),
        { key: 'logout', label: 'auth.logout', icon: 'right-from-bracket', run: () => logout() }
      ]
    }]
  })
})

/** The entry of a page, with the right of its route. */
function page(key: string, label: string, icon: string, to: string, more: Partial<MenuEntry> = {}): MenuEntry {
  return { key, label, icon, to, right: routeRight(to), ...more }
}
