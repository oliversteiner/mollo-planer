<script setup lang="ts">
import type { ContactKind } from '../../graphql/generated/graphql'
import { contactName, type Contact } from '../../utils/contact'

/**
 * Create or change a contact: person or organization, the structured address (street and house number apart, as the
 * Swiss QR bill needs it), e-mail, phone, language and an internal note. An app that calls its contacts something else
 * (customers, venues) gives its own words with `texts`.
 */
export interface ContactFormTexts {
  create: string
  edit: string
  hint: string
  locale: string
  localeHint: string
  notesHint: string
}

const props = withDefaults(defineProps<{
  open: boolean
  contact?: Contact | null
  texts?: Partial<ContactFormTexts>
  defaultCountry?: string
  defaultLocale?: Contact['locale']
}>(), { contact: null, texts: () => ({}), defaultCountry: 'CH', defaultLocale: 'DE' })
const emit = defineEmits<{ close: [], saved: [id: string, name: string] }>()

const { t } = useI18n()
const { errors, pending, run } = useGraphqlForm()
const { save } = useContactStore()

const state = reactive({ company: '', name: '', street: '', houseNumber: '', postalCode: '', city: '', country: '', email: '', phone: '', locale: 'DE' as Contact['locale'], notes: '' })
/** What the person chose; until then the type of a new contact follows the company. */
const chosenKind = ref<ContactKind | null>(null)
const kind = computed<string | null>({
  get: () => chosenKind.value ?? (state.company.trim() ? 'ORGANIZATION' : 'PERSON'),
  set: (value) => { chosenKind.value = value as ContactKind }
})

watch(() => props.open, (open) => {
  if (open) {
    errors.value = {}
    const contact = props.contact
    chosenKind.value = contact?.kind ?? null
    Object.assign(state, {
      company: contact?.company ?? '',
      name: contact?.name ?? '',
      street: contact?.street ?? '',
      houseNumber: contact?.houseNumber ?? '',
      postalCode: contact?.postalCode ?? '',
      city: contact?.city ?? '',
      country: contact?.country ?? props.defaultCountry,
      email: contact?.email ?? '',
      phone: contact?.phone ?? '',
      locale: contact?.locale ?? props.defaultLocale,
      notes: contact?.notes ?? ''
    })
  }
}, { immediate: true })

const open = computed({
  get: () => props.open,
  set: (value: boolean) => {
    if (!value) {
      emit('close')
    }
  }
})

const kinds = computed(() => (['ORGANIZATION', 'PERSON'] as const).map(value => ({ label: t(`addressbook.kinds.${value}`), value })))
const locales = computed(() => (['DE', 'EN'] as const).map(value => ({ label: t(`locale.${value}`), value })))

async function submit(): Promise<void> {
  const input = {
    kind: kind.value as ContactKind,
    company: state.company.trim() || null,
    name: state.name.trim(),
    street: state.street.trim(),
    houseNumber: state.houseNumber.trim() || null,
    postalCode: state.postalCode.trim(),
    city: state.city.trim(),
    country: state.country.trim().toUpperCase(),
    email: state.email.trim() || null,
    phone: state.phone.trim() || null,
    locale: state.locale,
    notes: state.notes.trim() || null
  }
  const savedId = await run(() => save(input, props.contact?.id))

  if (savedId) {
    emit('saved', savedId, contactName(input))
    emit('close')
  }
}
</script>

<template>
  <AppDialog
    v-model:open="open"
    :label="contact ? texts.edit ?? t('addressbook.edit') : texts.create ?? t('addressbook.create')"
    :description="texts.hint"
  >
    <form
      id="contact-form"
      class="wa-stack wa-gap-m"
      @submit.prevent="submit"
    >
      <FormInput
        v-model="state.company"
        name="company"
        :label="t('addressbook.company')"
        :error="errors.company"
        autocomplete="organization"
        autofocus
      />
      <FormInput
        v-model="state.name"
        name="name"
        :label="t('addressbook.name')"
        :error="errors.name"
        autocomplete="name"
        required
      />
      <FormSelect
        v-model="kind"
        name="kind"
        :items="kinds"
        :label="t('addressbook.kind')"
        :error="errors.kind"
      />
      <div class="contact-pair">
        <FormInput
          v-model="state.street"
          name="street"
          :label="t('addressbook.street')"
          :error="errors.street"
          required
        />
        <FormInput
          v-model="state.houseNumber"
          name="houseNumber"
          :label="t('addressbook.houseNumber')"
          :error="errors.houseNumber"
        />
      </div>
      <div class="contact-pair contact-pair-start">
        <FormInput
          v-model="state.postalCode"
          name="postalCode"
          :label="t('addressbook.postalCode')"
          :error="errors.postalCode"
          required
        />
        <FormInput
          v-model="state.city"
          name="city"
          :label="t('addressbook.city')"
          :error="errors.city"
          required
        />
      </div>
      <FormInput
        v-model="state.country"
        name="country"
        :label="t('addressbook.country')"
        :hint="t('addressbook.countryHint')"
        :error="errors.country"
        maxlength="2"
        required
      />
      <FormInput
        v-model="state.email"
        type="email"
        name="email"
        :label="t('addressbook.email')"
        :error="errors.email"
      />
      <FormInput
        v-model="state.phone"
        type="tel"
        name="phone"
        :label="t('addressbook.phone')"
        :error="errors.phone"
        autocomplete="tel"
      />
      <FormSelect
        v-model="state.locale"
        name="locale"
        :items="locales"
        :label="texts.locale ?? t('addressbook.locale')"
        :hint="texts.localeHint"
        :error="errors.locale"
      />
      <FormTextarea
        v-model="state.notes"
        name="notes"
        :label="t('addressbook.notes')"
        :hint="texts.notesHint ?? t('addressbook.notesHint')"
        :error="errors.notes"
      />
    </form>

    <template #footer>
      <wa-button
        appearance="plain"
        variant="neutral"
        @click="open = false"
      >
        {{ t('common.cancel') }}
      </wa-button>
      <wa-button
        type="submit"
        form="contact-form"
        variant="brand"
        :loading="pending"
      >
        {{ t('common.save') }}
      </wa-button>
    </template>
  </AppDialog>
</template>

<style scoped>
.contact-pair {
  display: grid;
  grid-template-columns: minmax(0, 3fr) minmax(0, 1fr);
  gap: var(--wa-space-s);
}

.contact-pair-start {
  grid-template-columns: minmax(0, 1fr) minmax(0, 3fr);
}
</style>
