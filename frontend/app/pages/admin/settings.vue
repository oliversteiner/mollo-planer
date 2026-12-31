<script setup lang="ts">
import { useMutation, useQuery } from '@vue/apollo-composable'
import { appSettingsQuery, setIconSetMutation, setProjectCreatorRoleMutation, updateAppSettingsMutation } from '~/graphql/admin'

const { t } = useI18n()
const toast = useToast()
const { load } = useViewer()

useHead({ title: () => t('admin.settings.title') })

const { result, refetch } = useQuery(appSettingsQuery, null, { fetchPolicy: 'network-only' })
const settings = computed(() => result.value?.appSettings)

const { mutate, loading } = useMutation(updateAppSettingsMutation)
const { mutate: mutateCreatorRole, loading: savingCreatorRole } = useMutation(setProjectCreatorRoleMutation)
const roleName = useRoleName()
const { roles: projectRoles } = useRoles('PROJECT')
// Only roles that may delete the project: the creator must keep it (§7.3).
const creatorRoleItems = computed(() => creatorRoles(projectRoles.value).map(role => ({ label: roleName(role), value: role.key })))

const creatorRoleKey = computed({
  get: () => settings.value?.projectCreatorRole.key ?? '',
  set: (key: string) => void setCreatorRole(key)
})

async function setCreatorRole(key: string): Promise<void> {
  const saved = await mutateCreatorRole({ key }).catch(() => null)

  if (saved) {
    toast.add({ title: t('admin.settings.creatorRoleSaved'), color: 'success' })
  }
}

// The icons of the installation. Only this browser can tell whether the Pro files are on the server.
const { mutate: mutateIcons, loading: savingIcons } = useMutation(setIconSetMutation)
const { proAvailable, checkPro, choose: showIcons } = useIconSet()
watch(() => settings.value?.icons, async (chosen) => {
  if (chosen === 'PRO') {
    await showIcons('pro')
  } else if (chosen === 'FREE') {
    await Promise.all([showIcons('free'), checkPro()])
  }
}, { immediate: true })

const iconItems = computed(() => [
  { label: t('admin.settings.iconsFree'), value: 'FREE' },
  // Chosen and gone missing: the choice stays visible, the warning below says why Free is shown.
  { label: t('admin.settings.iconsPro'), value: 'PRO', disabled: !proAvailable.value && settings.value?.icons !== 'PRO' }
])

const icons = computed({
  get: () => settings.value?.icons ?? 'FREE',
  set: (value: string) => void setIcons(value === 'PRO' ? 'PRO' : 'FREE')
})

async function setIcons(value: 'FREE' | 'PRO'): Promise<void> {
  const saved = await mutateIcons({ icons: value }).catch(() => null)

  if (saved) {
    // The settings have no id, so the answer of the mutation does not reach the query by itself.
    // The watcher above then shows the set.
    await refetch()
    toast.add({ title: t('admin.settings.iconsSaved'), color: 'success' })
  }
}

async function setTwoFactor(enabled: boolean): Promise<void> {
  const saved = await mutate({ twoFactorEnabled: enabled }).catch(() => null)

  if (saved) {
    toast.add({ title: enabled ? t('admin.settings.twoFactorOn') : t('admin.settings.twoFactorOff'), color: enabled ? 'success' : 'warning' })
    // Switching on may lock this very session (password-only login).
    await load()
  }
}
</script>

<template>
  <PageFrame
    :title="t('admin.settings.title')"
    :breadcrumbs="[{ label: t('nav.admin') }, { label: t('admin.settings.title') }]"
  >
    <wa-card class="admin-settings-card">
      <h2
        slot="header"
        class="wa-heading-m"
      >
        {{ t('admin.settings.twoFactorTitle') }}
      </h2>

      <LoadingState
        v-if="!settings"
      />
      <div
        v-else
        class="wa-stack wa-gap-m"
      >
        <FormSwitch
          :model-value="settings.twoFactorEnabled"
          :label="t('admin.settings.twoFactorLabel')"
          :hint="t('admin.settings.twoFactorDescription')"
          :disabled="!settings.twoFactorSwitchable || loading"
          @update:model-value="setTwoFactor"
        />
        <AppCallout
          v-if="!settings.twoFactorSwitchable"
          variant="brand"
          :title="t('admin.settings.notSwitchable')"
        />
        <AppCallout
          v-else-if="!settings.twoFactorEnabled"
          variant="warning"
          :title="t('admin.settings.offWarning')"
        />
      </div>
    </wa-card>

    <wa-card class="admin-settings-card">
      <h2
        slot="header"
        class="wa-heading-m"
      >
        {{ t('admin.settings.creatorRoleTitle') }}
      </h2>

      <LoadingState
        v-if="!settings"
      />
      <FormSelect
        v-else
        v-model="creatorRoleKey"
        :items="creatorRoleItems"
        :label="t('admin.settings.creatorRoleLabel')"
        :hint="t('admin.settings.creatorRoleHint')"
        :disabled="savingCreatorRole"
      />
    </wa-card>

    <wa-card class="admin-settings-card">
      <h2
        slot="header"
        class="wa-heading-m"
      >
        {{ t('admin.settings.iconsTitle') }}
      </h2>

      <LoadingState
        v-if="!settings"
      />
      <div
        v-else
        class="wa-stack wa-gap-m"
      >
        <FormSelect
          v-model="icons"
          :items="iconItems"
          :label="t('admin.settings.iconsLabel')"
          :hint="t('admin.settings.iconsHint')"
          :disabled="savingIcons"
        />
        <AppCallout
          v-if="proAvailable === false"
          :variant="settings.icons === 'PRO' ? 'warning' : 'brand'"
          :title="settings.icons === 'PRO' ? t('admin.settings.iconsProGone') : t('admin.settings.iconsProMissing')"
          :description="t('admin.settings.iconsProGuide')"
        />
      </div>
    </wa-card>
  </PageFrame>
</template>

<style scoped>
.admin-settings-card {
  max-inline-size: 42rem;
}
</style>
