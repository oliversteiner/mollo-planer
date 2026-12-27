<script setup lang="ts" generic="TContact extends Contact">
import { matchesSearch } from '#layers/core/app/utils/text-search'
import { HELP_CONTACT_ARCHIVE, HELP_CONTACT_UPDATE } from '../../composables/useContactStore'
import { contactName, type Contact } from '../../utils/contact'

/**
 * The contacts of the address book with a search, the switch for the archived ones and a menu each. Contacts are never
 * deleted, only archived. The app gives the contacts (from useContacts or its own query) and may add a line to each with
 * the slot `meta`.
 */
export interface ContactListTexts {
  edit: string
  none: string
  noneHint: string
  noneArchived: string
}

const props = withDefaults(defineProps<{
  contacts: readonly TContact[]
  loading?: boolean
  /** The page of a contact; without it the name is no link. */
  to?: (contact: TContact) => string
  searchable?: boolean
  texts?: Partial<ContactListTexts>
}>(), { loading: false, to: undefined, searchable: true, texts: () => ({}) })
const emit = defineEmits<{ edit: [contact: TContact], archived: [contact: TContact, archived: boolean] }>()
defineSlots<{ meta?: (props: { contact: TContact }) => unknown }>()

const showArchived = defineModel<boolean>('showArchived', { default: false })

const { t } = useI18n()
const { setArchived } = useContactStore()
const search = ref('')
const shown = computed(() => props.searchable
  ? props.contacts.filter(contact => matchesSearch(search.value, [contact.company ?? '', contact.name, contact.postalCode, contact.city, contact.email ?? '']))
  : props.contacts)

async function archive(contact: TContact, archived: boolean): Promise<void> {
  if (await setArchived(contact.id, archived)) {
    emit('archived', contact, archived)
  }
}

function actions(contact: TContact) {
  return [[
    { label: props.texts.edit ?? t('addressbook.edit'), icon: 'pen', help: HELP_CONTACT_UPDATE, onSelect: () => { emit('edit', contact) } },
    contact.archived
      ? { label: t('addressbook.bringBack'), icon: 'box-open', help: HELP_CONTACT_ARCHIVE, onSelect: () => { void archive(contact, false) } }
      : { label: t('addressbook.archive'), icon: 'box-archive', help: HELP_CONTACT_ARCHIVE, onSelect: () => { void archive(contact, true) } }
  ]]
}
</script>

<template>
  <FormInput
    v-if="searchable"
    v-model="search"
    type="search"
    name="contact-search"
    :label="t('addressbook.search')"
  />
  <FormSwitch
    v-model="showArchived"
    :label="t('addressbook.showArchived')"
  />

  <LoadingState v-if="loading" />
  <EmptyState
    v-else-if="contacts.length === 0"
    icon="address-book"
    :title="showArchived ? texts.noneArchived ?? t('addressbook.noneArchived') : texts.none ?? t('addressbook.none')"
    :description="showArchived ? undefined : texts.noneHint"
  />
  <EmptyState
    v-else-if="shown.length === 0"
    icon="address-book"
    :title="t('addressbook.noneFound')"
  />
  <ul
    v-else
    class="contacts-list wa-list-plain"
  >
    <li
      v-for="contact in shown"
      :key="contact.id"
      class="contacts-row"
    >
      <span class="contacts-text">
        <span class="contacts-name">
          <NuxtLink
            v-if="to"
            :to="to(contact)"
            class="contacts-name-text"
          >{{ contactName(contact) }}</NuxtLink>
          <span
            v-else
            class="contacts-name-text"
          >{{ contactName(contact) }}</span>
          <wa-badge
            v-if="contact.archived"
            variant="neutral"
            appearance="filled"
          >
            {{ t('addressbook.archivedBadge') }}
          </wa-badge>
        </span>
        <span class="contacts-meta">{{ [contact.company ? contact.name : null, `${contact.postalCode} ${contact.city}`].filter(Boolean).join(' · ') }}</span>
        <span
          v-if="$slots.meta"
          class="contacts-meta"
        ><slot
          name="meta"
          :contact="contact"
        /></span>
      </span>
      <ActionMenu
        :items="actions(contact)"
        :label="t('addressbook.actions', { name: contactName(contact) })"
        size="m"
      />
    </li>
  </ul>
</template>

<style scoped>
.contacts-list {
  margin: 0;
  padding: 0;
  border: var(--wa-border-width-s) var(--wa-border-style) var(--wa-color-surface-border);
  border-radius: var(--wa-border-radius-l);
}

.contacts-row {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: var(--wa-space-s);
  padding: var(--wa-space-s) var(--wa-space-m);
}

.contacts-row + .contacts-row {
  border-block-start: var(--wa-border-width-s) var(--wa-border-style) var(--wa-color-surface-border);
}

.contacts-text {
  display: flex;
  flex: 1;
  flex-direction: column;
  min-inline-size: 0;
}

.contacts-name {
  display: flex;
  align-items: center;
  gap: var(--wa-space-xs);
  font-weight: var(--wa-font-weight-semibold);
}

.contacts-name-text {
  overflow: hidden;
  color: inherit;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.contacts-meta {
  color: var(--wa-color-text-quiet);
  font-size: var(--wa-font-size-s);
}
</style>
