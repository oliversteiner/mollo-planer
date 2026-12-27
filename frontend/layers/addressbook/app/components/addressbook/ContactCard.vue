<script setup lang="ts">
import { addressLines, type Contact } from '../../utils/contact'

/** The address of a contact, how to reach it, its language and the internal note. */
defineProps<{
  contact: Contact
  /** What the language stands for, for example «Language of the invoices». */
  localeLabel?: string
  homeCountry?: string
}>()

const { t } = useI18n()
</script>

<template>
  <wa-card>
    <h2
      slot="header"
      class="wa-heading-m"
    >
      {{ t('addressbook.address') }}
    </h2>
    <div class="wa-stack wa-gap-2xs wa-body-s">
      <span
        v-for="(line, index) in addressLines(contact, homeCountry)"
        :key="index"
      >{{ line }}</span>
      <span v-if="contact.email">{{ contact.email }}</span>
      <span v-if="contact.phone">{{ contact.phone }}</span>
      <span class="wa-color-text-quiet">{{ t('addressbook.kind') }}: {{ t(`addressbook.kinds.${contact.kind}`) }}</span>
      <span class="wa-color-text-quiet">{{ localeLabel ?? t('addressbook.locale') }}: {{ t(`locale.${contact.locale}`) }}</span>
      <p
        v-if="contact.notes"
        class="wa-color-text-quiet contact-notes"
      >
        {{ contact.notes }}
      </p>
    </div>
  </wa-card>
</template>

<style scoped>
.contact-notes {
  margin: var(--wa-space-xs) 0 0;
  white-space: pre-line;
}
</style>
