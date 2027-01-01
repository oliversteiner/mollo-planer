<script setup lang="ts">
import type { ActionMenuItem } from '~/components/ActionMenu.vue'
import type { AdminUsersQuery } from '~/graphql/generated/graphql'
import { formatDateTime } from '~/utils/dates'

/**
 * One person in Administration → Benutzer: picture, name with the role, address, second factor, menu. A deactivated
 * person (Auftrag 111) looks like a deactivated agent: quiet, with the mark, and since when instead of the factor.
 */
type User = AdminUsersQuery['users'][number]

const props = defineProps<{
  user: User
  items: ActionMenuItem[][]
  isSelf?: boolean
}>()

const { t, localeProperties } = useI18n()
const roleName = useRoleName()
const language = computed(() => localeProperties.value.language ?? 'de-CH')
const quiet = computed(() => !props.user.isActive)

const factorLabel = computed(() => {
  const { twoFactorConfirmed, hasPasskey } = props.user

  if (twoFactorConfirmed && hasPasskey) {
    return t('admin.users.factorBoth')
  }
  if (twoFactorConfirmed) {
    return t('admin.users.factorApp')
  }

  return hasPasskey ? t('admin.users.factorPasskey') : t('admin.users.factorNone')
})
</script>

<template>
  <li
    class="users-row"
    :data-quiet="quiet ? '' : undefined"
  >
    <UserAvatar
      :name="user.name"
      :src="user.avatarUrl"
      size="md"
      class="users-avatar"
    />
    <span class="users-text">
      <span class="users-name">
        <span class="users-name-text">{{ user.name }}</span>
        <wa-badge
          v-if="!user.role.isDefault"
          :title="t('admin.users.role')"
          variant="brand"
          appearance="filled"
        >
          {{ roleName(user.role) }}
        </wa-badge>
        <wa-badge
          v-if="quiet"
          variant="neutral"
        >
          {{ t('admin.users.deactivated') }}
        </wa-badge>
        <span
          v-if="isSelf"
          class="users-you"
        >({{ t('settings.members.you') }})</span>
      </span>
      <span class="users-email">{{ user.email }}</span>
    </span>
    <span
      v-if="quiet && user.deactivatedAt"
      class="users-since"
    >{{ t('admin.users.deactivatedSince', { date: formatDateTime(user.deactivatedAt, language) }) }}</span>
    <wa-badge
      v-else-if="!quiet"
      :variant="user.twoFactorConfirmed || user.hasPasskey ? 'success' : 'warning'"
      appearance="filled"
    >
      {{ factorLabel }}
    </wa-badge>
    <ActionMenu
      :items="items"
      :label="t('admin.users.actions', { name: user.name })"
      size="m"
    />
  </li>
</template>

<style scoped>
.users-row {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: var(--wa-space-s);
  padding: var(--wa-space-s) var(--wa-space-m);
}

.users-row + .users-row {
  border-block-start: var(--wa-border-width-s) var(--wa-border-style) var(--wa-color-surface-border);
}

.users-text {
  display: flex;
  flex: 1;
  flex-direction: column;
  min-inline-size: 0;
}

.users-name {
  display: flex;
  align-items: center;
  gap: var(--wa-space-xs);
  font-weight: var(--wa-font-weight-semibold);
}

.users-name-text {
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.users-you {
  color: var(--wa-color-text-quiet);
  font-size: var(--wa-font-size-s);
  font-weight: var(--wa-font-weight-normal);
}

.users-email {
  overflow: hidden;
  color: var(--wa-color-text-quiet);
  font-size: var(--wa-font-size-s);
  text-overflow: ellipsis;
  white-space: nowrap;
}

.users-row[data-quiet] .users-avatar {
  filter: grayscale(1);
}

.users-row[data-quiet] .users-name-text {
  color: var(--wa-color-text-quiet);
}

.users-since {
  color: var(--wa-color-text-quiet);
  font-size: var(--wa-font-size-s);
}

/* No room beside the name: the mark goes below it, the date below the address. */
@media (max-width: 40em) {
  .users-row[data-quiet] .users-name {
    flex-wrap: wrap;
  }

  .users-since {
    order: 1;
    flex-basis: 100%;
  }
}
</style>
