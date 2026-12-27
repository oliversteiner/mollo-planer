<script setup lang="ts">
import type { Contact } from '#layers/addressbook/app/utils/contact'

/**
 * Create or change a customer of the billing (Auftrag 39 D): the form of the address book with the words of an invoice.
 * Invoices already issued keep the address they were issued with.
 */
defineProps<{ open: boolean, customer?: Contact | null }>()
const emit = defineEmits<{ close: [], saved: [id: string, name: string] }>()

const { t } = useI18n()
const texts = computed(() => ({
  create: t('billing.customers.create'),
  edit: t('billing.customers.edit'),
  hint: t('billing.customers.formHint'),
  locale: t('billing.customers.locale'),
  localeHint: t('billing.customers.localeHint'),
  notesHint: t('billing.customers.notesHint')
}))
</script>

<template>
  <AddressbookContactFormModal
    :open="open"
    :contact="customer"
    :texts="texts"
    @close="emit('close')"
    @saved="(id, name) => emit('saved', id, name)"
  />
</template>
