<script setup lang="ts">
import { useMutation, useQuery } from '@vue/apollo-composable'
import type { ActionMenuItem } from '~/components/ActionMenu.vue'
import type { AdminUsersQuery } from '~/graphql/generated/graphql'
import { adminUsersQuery, approveUserMutation, deleteUserMutation, rejectUserMutation, resetUserTwoFactorMutation } from '~/graphql/admin'
import { deleteUserAvatarMutation } from '~/graphql/profile'
import { HELP_DEACTIVATE_USER, HELP_REACTIVATE_USER } from '~/composables/useUserActivation'

type User = AdminUsersQuery['users'][number]

const { t } = useI18n()
const toast = useToast()
const { viewer, can } = useViewer()

useHead({ title: () => t('admin.users.title') })

const { result, loading, refetch } = useQuery(adminUsersQuery, null, { fetchPolicy: 'cache-and-network' })
const query = ref('')

// The button is in the page actions, which the calm view hides.
useCommands(() => [{
  id: 'users-invite',
  label: t('admin.users.invite'),
  icon: 'user-plus',
  group: 'action',
  run: () => startEditing()
}])
const allUsers = computed(() => [...(result.value?.users ?? [])])
const users = computed(() => {
  const words = query.value.toLowerCase().split(/\s+/).filter(Boolean)

  return allUsers.value
    .filter(user => words.every(word => `${user.name} ${user.email}`.toLowerCase().includes(word)))
    .sort((a, b) => a.name.localeCompare(b.name))
})

const editing = ref<{ user?: User } | null>(null)
const confirming = ref<{ kind: ConfirmKind, user: User } | null>(null)
/** The target stays while the dialog closes: its text must not change on the way out. */
const confirmOpen = ref(false)

const options = { refetchQueries: 'active' as const, awaitRefetchQueries: true }
const { mutate: resetTwoFactor } = useMutation(resetUserTwoFactorMutation, options)
const { mutate: deleteUser } = useMutation(deleteUserMutation, options)
const { mutate: deleteAvatar } = useMutation(deleteUserAvatarMutation, options)
const { mutate: approveUser } = useMutation(approveUserMutation, options)
const { mutate: rejectUser } = useMutation(rejectUserMutation, options)
const activation = useUserActivation()

/**
 * Self-registered accounts waiting for approval, newest first. The search does
 * not hide them: the approval queue always shows everyone who waits.
 */
const pendingUsers = computed(() => allUsers.value
  .filter(user => !user.approved && user.isActive)
  .sort((a, b) => b.createdAt.localeCompare(a.createdAt)))
const people = computed(() => users.value.filter(user => user.approved && !user.isAgent && user.isActive))
const peopleTotal = computed(() => allUsers.value.filter(user => user.approved && !user.isAgent && user.isActive).length)
/** Folded below the others, as with the agents (Auftrag 111). */
const deactivated = computed(() => users.value.filter(user => !user.isAgent && !user.isActive))

/** Agents have their own page (Auftrag 78): here only the number and the way there (docs/ux-agenten.md 6.7). */
const agentCount = computed(() => allUsers.value.filter(user => user.approved && user.isAgent).length)
const canManageAgents = computed(() => can('AGENTS_MANAGE'))

/**
 * A failed approval or rejection (for example because the account was already
 * approved in the meantime) reloads the list, so the screen shows the real state.
 */
async function approve(user: User): Promise<void> {
  try {
    await approveUser({ id: user.id }, { context: { silentErrors: true } })
    toast.add({ title: t('admin.users.pending.approved', { name: user.name }), color: 'success' })
  } catch {
    await refetch()
    toast.add({ title: t('admin.users.pending.failed'), color: 'error' })
  }
}

function startEditing(user?: User): void {
  editing.value = user ? { user } : {}
}

function ask(kind: ConfirmKind, user: User): void {
  confirming.value = { kind, user }
  confirmOpen.value = true
}

function actions(user: User): ActionMenuItem[][] {
  const isSelf = user.id === viewer.value?.id
  const items: ActionMenuItem[] = [
    { label: t('common.edit'), icon: 'pen', onSelect: () => startEditing(user) }
  ]

  items.push({ label: t('admin.users.resetTwoFactor'), icon: 'shield-halved', onSelect: () => ask('reset', user) })

  if (user.avatarUrl) {
    items.push({ label: t('admin.users.removeAvatar'), icon: 'image-slash', onSelect: () => ask('avatar', user) })
  }

  // The backend refuses deactivating and deleting one's own account; do not offer it.
  if (isSelf) {
    return [items]
  }
  const activation: ActionMenuItem = user.isActive
    ? { label: t('admin.users.deactivate.confirm'), icon: 'user-slash', color: 'error', onSelect: () => ask('deactivate', user) }
    : { label: t('admin.users.reactivate.confirm'), icon: 'rotate-left', onSelect: () => ask('reactivate', user) }

  return [items, [activation, { label: t('common.delete'), icon: 'trash', color: 'error', onSelect: () => ask('delete', user) }]]
}

async function confirm(): Promise<void> {
  const target = confirming.value

  if (!target) {
    return
  }
  const id = target.user.id

  if (target.kind === 'reset') {
    await resetTwoFactor({ id })
    toast.add({ title: t('admin.users.resetDone', { name: target.user.name }), color: 'success' })
  } else if (target.kind === 'deactivate' || target.kind === 'reactivate') {
    // Without a recent password this throws: the dialog then asks for it in its own field.
    await activation[target.kind](id)
    toast.add({ title: t(`admin.users.${target.kind}.done`, { name: target.user.name }), color: 'success' })
  } else if (target.kind === 'avatar') {
    await deleteAvatar({ id })
  } else if (target.kind === 'reject') {
    try {
      await rejectUser({ id }, { context: { silentErrors: true } })
    } catch {
      await refetch()
      toast.add({ title: t('admin.users.pending.failed'), color: 'error' })
      return
    }
    toast.add({ title: t('admin.users.pending.rejected', { name: target.user.name }), color: 'success' })
  } else {
    try {
      await deleteUser({ id })
    } catch (error) {
      // For example: the only person who may delete a project (§7.3).
      const reason = refusalMessage(error)

      if (reason) {
        toast.add({ title: reason, color: 'error', duration: 0 })
      }
      return
    }
    toast.add({ title: t('admin.users.deleted', { name: target.user.name }), color: 'success' })
  }
}

type ConfirmKind = 'reset' | 'delete' | 'avatar' | 'reject' | 'deactivate' | 'reactivate'

/** Title, text and button of each confirmation; the name of the person fills the title. */
const confirmCopy: Record<ConfirmKind, (name: string) => { title: string, description: string, label: string }> = {
  reset: name => ({ title: t('admin.users.resetTitle', { name }), description: t('admin.users.resetDescription', { name }), label: t('admin.users.resetConfirm') }),
  avatar: name => ({ title: t('admin.users.avatarTitle', { name }), description: t('admin.users.avatarDescription'), label: t('admin.users.removeAvatar') }),
  reject: name => ({ title: t('admin.users.pending.rejectTitle', { name }), description: t('admin.users.pending.rejectDescription'), label: t('admin.users.pending.reject') }),
  deactivate: name => ({ title: t('admin.users.deactivate.title', { name }), description: t('admin.users.deactivate.description'), label: t('admin.users.deactivate.confirm') }),
  reactivate: name => ({ title: t('admin.users.reactivate.title', { name }), description: t('admin.users.reactivate.description'), label: t('admin.users.reactivate.confirm') }),
  delete: name => ({ title: t('admin.users.deleteTitle', { name }), description: t('admin.users.deleteDescription'), label: t('common.delete') })
}

const HELP: Partial<Record<ConfirmKind, string>> = { deactivate: HELP_DEACTIVATE_USER, reactivate: HELP_REACTIVATE_USER }

const confirmTexts = computed(() => confirmCopy[confirming.value?.kind ?? 'delete'](confirming.value?.user.name ?? ''))
</script>

<template>
  <PageFrame
    :title="t('admin.users.title')"
    :breadcrumbs="[{ label: t('nav.admin') }, { label: t('admin.users.title') }]"
  >
    <template #actions>
      <wa-button
        variant="brand"
        @click="startEditing()"
      >
        <wa-icon
          slot="start"
          name="user-plus"
        ></wa-icon>
        {{ t('admin.users.invite') }}
      </wa-button>
    </template>

    <FormInput
      v-model="query"
      :placeholder="t('settings.members.search')"
      type="search"
      name="people-filter"
      autocomplete="off"
      data-1p-ignore
      data-lpignore="true"
      :label="t('settings.members.search')"
      hide-label
      class="users-search"
    >
      <template #start>
        <wa-icon
          slot="start"
          name="magnifying-glass"
        ></wa-icon>
      </template>
    </FormInput>

    <LoadingState
      v-if="loading && !result"
    />
    <template v-else>
      <AdminPendingUsers
        :users="pendingUsers"
        @approve="approve"
        @reject="ask('reject', $event)"
      />

      <section class="users-section">
        <h2 class="wa-heading-m">
          <TabLabel
            :label="t('admin.users.sections.users')"
            :count="people.length"
          />
        </h2>
        <p
          v-if="!people.length && !deactivated.length"
          class="users-empty"
        >
          {{ query.trim() && peopleTotal ? t('admin.users.sections.noMatches') : t('admin.users.sections.noUsers') }}
        </p>
        <ul
          v-else-if="people.length"
          class="users-list wa-list-plain"
        >
          <AdminUserRow
            v-for="user in people"
            :key="user.id"
            :user="user"
            :items="actions(user)"
            :is-self="user.id === viewer?.id"
          />
        </ul>
      </section>

      <wa-details v-if="deactivated.length">
        <span slot="summary">
          <TabLabel
            :label="t('admin.users.deactivated')"
            :count="deactivated.length"
          />
        </span>
        <ul class="users-list wa-list-plain">
          <AdminUserRow
            v-for="user in deactivated"
            :key="user.id"
            :user="user"
            :items="actions(user)"
          />
        </ul>
      </wa-details>

      <p
        v-if="agentCount > 0"
        class="users-agents"
      >
        <i18n-t
          v-if="canManageAgents"
          :keypath="agentCount === 1 ? 'agents.usersPage.linkOne' : 'agents.usersPage.link'"
          scope="global"
        >
          <template #count>
            {{ agentCount }}
          </template>
          <template #link>
            <NuxtLink to="/admin/agents">
              {{ t('agents.title') }}
            </NuxtLink>
          </template>
        </i18n-t>
        <template v-else>
          {{ agentCount === 1 ? t('agents.usersPage.noRightOne') : t('agents.usersPage.noRight', { count: agentCount }) }}
        </template>
      </p>
    </template>

    <AdminUserFormModal
      :target="editing"
      @close="editing = null"
    />
    <ConfirmModal
      :open="confirmOpen"
      :title="confirmTexts.title"
      :description="confirmTexts.description"
      :confirm-label="confirmTexts.label"
      :action="confirm"
      :confirm-variant="confirming?.kind === 'reactivate' ? 'brand' : 'danger'"
      :requires-password="confirming?.kind === 'deactivate' || confirming?.kind === 'reactivate'"
      :data-help="confirming ? HELP[confirming.kind] : undefined"
      @close="confirmOpen = false"
    />
  </PageFrame>
</template>

<style scoped>
.users-section {
  display: flex;
  flex-direction: column;
  gap: var(--wa-space-s);
}

.users-empty {
  margin: 0;
  color: var(--wa-color-text-quiet);
}

.users-agents {
  margin: 0;
  color: var(--wa-color-text-quiet);
}

.users-search {
  max-inline-size: 24rem;
}

.users-list {
  margin: 0;
  padding: 0;
  border: var(--wa-border-width-s) var(--wa-border-style) var(--wa-color-surface-border);
  border-radius: var(--wa-border-radius-l);
}
</style>
