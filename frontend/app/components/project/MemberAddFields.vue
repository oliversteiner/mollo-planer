<script setup lang="ts">
import type { PersonGroup } from '~/components/form/PersonSelect.vue'

/**
 * The two fields to add a member, «Person» and «Rolle», for «Projekt › Mitglieder» and «Neues Projekt» (Auftrag 89).
 * The rule for agents is in `useMemberChoice`; here it only shows: for an agent the role is fixed and the hint says why.
 * The button stays with the caller, because adding differs (a mutation there, a list in the dialog here).
 */
defineProps<{
  groups: readonly PersonGroup[]
  roleItems: { label: string, value: string }[]
  /** The chosen person is an agent: the role is fixed. */
  isAgent: boolean
}>()

const userId = defineModel<string | null>('userId', { default: null })
const role = defineModel<string>('role', { default: '' })

const { t } = useI18n()
</script>

<template>
  <FormPersonSelect
    v-model="userId"
    :groups="groups"
    :label="t('settings.members.person')"
    class="member-add-person"
  />
  <FormSelect
    v-model="role"
    :items="roleItems"
    :label="t('settings.members.role')"
    :disabled="isAgent"
    class="member-add-role"
  />
  <!-- Under the whole row, not at the role field: a hint there pushes the role field off the line of the person. -->
  <p
    v-if="isAgent"
    class="member-add-hint"
  >
    {{ t('settings.members.agentRoleFixed') }}
  </p>
</template>

<style scoped>
.member-add-person {
  flex: 1 1 14rem;
  min-inline-size: 14rem;
}

.member-add-role {
  inline-size: var(--member-add-role-width, 9rem);
}

.member-add-hint {
  flex-basis: 100%;
  margin: 0;
  font-size: var(--wa-font-size-s);
  color: var(--wa-color-text-quiet);
}
</style>
