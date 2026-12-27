<script setup lang="ts">
import { useQuery } from '@vue/apollo-composable'
import { HELP_CONTACT_CREATE } from '#layers/addressbook/app/composables/useContactStore'
import { contactName, type Contact } from '#layers/addressbook/app/utils/contact'
import { customersQuery } from '~/graphql/billing'

/**
 * Customers of the billing (Auftrag 39 D): the list of the address book (layers/addressbook, Auftrag 135) with the
 * projects of each. Customers are never deleted; an archived one keeps its invoices and is not offered for projects any
 * more.
 */
const { t } = useI18n()
const toast = useToast()

useHead({ title: () => t('billing.customers.title') })

const showArchived = ref(false)
const { result, loading } = useQuery(customersQuery, () => ({ archived: showArchived.value }), { fetchPolicy: 'cache-and-network' })
const customers = computed(() => result.value?.customers ?? [])

const editing = ref<Contact | null>(null)
const creating = ref(false)

const texts = computed(() => ({
  edit: t('billing.customers.edit'),
  none: t('billing.customers.none'),
  noneHint: t('billing.customers.noneHint'),
  noneArchived: t('billing.customers.noneArchived')
}))

function onSaved(_id: string, name: string): void {
  toast.add({ title: t('billing.customers.saved', { name }), color: 'success' })
}

function onArchived(customer: Contact, archived: boolean): void {
  toast.add({ title: t(archived ? 'billing.customers.archivedDone' : 'billing.customers.backDone', { name: contactName(customer) }), color: 'success' })
}
</script>

<template>
  <PageFrame
    :title="t('billing.customers.title')"
    :breadcrumbs="[{ label: t('nav.billing') }, { label: t('billing.customers.title') }]"
  >
    <template #actions>
      <wa-button
        variant="brand"
        :data-help="HELP_CONTACT_CREATE"
        @click="creating = true"
      >
        <wa-icon
          slot="start"
          name="plus"
        ></wa-icon>
        {{ t('billing.customers.create') }}
      </wa-button>
    </template>

    <AddressbookContactList
      v-model:show-archived="showArchived"
      :contacts="customers"
      :loading="loading && !result"
      :to="customer => `/billing/customers/${customer.id}`"
      :searchable="false"
      :texts="texts"
      @edit="editing = $event"
      @archived="onArchived"
    >
      <template #meta="{ contact }">
        {{ t('billing.customers.projectCount', contact.projects.length) }}
      </template>
    </AddressbookContactList>

    <BillingCustomerFormModal
      :open="creating || editing !== null"
      :customer="editing"
      @close="creating = false; editing = null"
      @saved="onSaved"
    />
  </PageFrame>
</template>
