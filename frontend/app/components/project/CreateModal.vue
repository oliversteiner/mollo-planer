<script setup lang="ts">
import { isEmptyDocument } from '~/utils/rich-text'
import { useMutation, useQuery } from '@vue/apollo-composable'
import { type PlanLocale, suggestPlanLocale } from '~/utils/plan-locale'
import { appSettingsQuery } from '~/graphql/admin'
import { templatesQuery } from '~/graphql/labels'
import { createProjectMutation } from '~/graphql/projects'
import { memberCandidatesQuery } from '~/graphql/settings'
import { nameFallbacks, outlineSize } from '~/utils/labels'

/**
 * New project (for people with projects.create; the backend checks it again),
 * optionally with its members right away (docs/fix-m1-mitglieder.md §2.2) and
 * from a template (labels and outline, docs/auftrag-m3.md 3.4).
 */
const open = defineModel<boolean>('open', { default: false })

const { t, locale } = useI18n()
const toast = useToast()
const { errors, pending, run } = useGraphqlForm()

const fromFile = ref(false)

/** The file takes the place of this dialog (Auftrag 55, rule R11): never two dialogs on top of each other. */
function startFromFile(): void {
  open.value = false
  fromFile.value = true
}

const state = reactive<{ name: string, description: Record<string, unknown> | null, icon: string | null, locale: PlanLocale, templateId: string }>({ name: '', description: null, icon: null, locale: suggestPlanLocale(locale.value), templateId: 'none' })

interface NewMember {
  userId: string
  name: string
  avatarUrl?: string | null
  isAgent?: boolean | null
  role: string
}

const members = ref<NewMember[]>([])

const { viewer } = useViewer()
const roleName = useRoleName()
const { roles, items: roleItems, defaultKey: defaultRole } = useRoles('PROJECT')
const { result: candidatesResult } = useQuery(memberCandidatesQuery, () => ({ projectId: null }), () => ({ enabled: open.value }))
const { result: settingsResult } = useQuery(appSettingsQuery, null, () => ({ enabled: open.value }))
const { result: templatesResult } = useQuery(templatesQuery, null, () => ({ enabled: open.value, fetchPolicy: 'cache-and-network' }))

const templateItems = computed(() => [
  { label: t('projects.create.noTemplate'), value: 'none' },
  ...(templatesResult.value?.templates ?? []).map(template => ({ label: template.name, value: template.id }))
])
const template = computed(() => (templatesResult.value?.templates ?? []).find(entry => entry.id === state.templateId) ?? null)
const fallbacks = computed(() => (template.value ? nameFallbacks(template.value.labels, state.locale) : 0))

/**
 * The person who creates the project becomes a member with the creator role,
 * admins too (docs/fix-m1-abnahme.md F3.3): fixed at the top of the list.
 */
const creatorRole = computed(() => settingsResult.value?.appSettings.projectCreatorRole ?? null)

const candidates = computed(() => candidatesResult.value?.memberCandidates ?? [])

/** The choice of a new member and the rule for agents live in one place (useMemberChoice, Auftrag 89). */
const { userId: person, role: personRole, isAgent: personIsAgent, roleItems: personRoleItems, reset: resetPerson } = useMemberChoice({ candidates, roles, defaultKey: defaultRole })

const personGroups = computed(() => {
  const taken = new Set(members.value.map(member => member.userId))

  return [{
    // The creator is in the list already and cannot be chosen.
    people: (candidatesResult.value?.memberCandidates ?? []).filter(candidate => candidate.id !== viewer.value?.id).map(candidate => ({
      id: candidate.id,
      name: candidate.name,
      avatarUrl: candidate.avatarUrl,
      isAgent: candidate.isAgent,
      disabledReason: taken.has(candidate.id) ? t('projects.create.inList') : null
    }))
  }]
})

function addMember(): void {
  const candidate = candidates.value.find(entry => entry.id === person.value)

  if (candidate) {
    members.value = [...members.value, { userId: candidate.id, name: candidate.name, avatarUrl: candidate.avatarUrl, isAgent: candidate.isAgent, role: personRole.value || defaultRole.value }]
    resetPerson()
  }
}

/** A member already in the list: an agent keeps the role Agent, a person never gets it. */
function listRoleItems(member: NewMember): { label: string, value: string }[] {
  return roleItems.value.filter(item => member.isAgent ? item.value === AGENT_ROLE : item.value !== AGENT_ROLE || item.value === member.role)
}

function removeMember(userId: string): void {
  members.value = members.value.filter(member => member.userId !== userId)
}

/** A message of the server for one row of the list (input.members.N.…). */
function memberError(index: number): string | undefined {
  return errors.value[`members.${index}.role`] ?? errors.value[`members.${index}.userId`]
}
const locales = computed(() => [
  { label: t('locale.DE'), value: 'DE' },
  { label: t('locale.EN'), value: 'EN' }
])

// 'active' includes the project choice in the sidebar.
const { mutate } = useMutation(createProjectMutation, { refetchQueries: 'active', awaitRefetchQueries: true })

async function submit(): Promise<void> {
  const result = await run(() => mutate({
    input: {
      name: state.name.trim(),
      description: isEmptyDocument(state.description) ? null : state.description,
      icon: state.icon,
      locale: state.locale,
      templateId: state.templateId === 'none' ? null : state.templateId,
      members: members.value.map(member => ({ userId: member.userId, role: member.role }))
    }
  }))
  const project = result?.data?.createProject

  if (project) {
    open.value = false
    toast.add({ title: t('projects.create.done', { name: project.name }), color: 'success' })
    await navigateTo(`/projects/${project.id}`)
  }
}

async function onFileImported(projectId: string): Promise<void> {
  open.value = false
  await navigateTo(`/projects/${projectId}`)
}

watch(open, (isOpen) => {
  if (isOpen) {
    Object.assign(state, { name: '', description: null, icon: null, locale: suggestPlanLocale(locale.value), templateId: 'none' })
    members.value = []
    resetPerson()
    errors.value = {}
  }
})
</script>

<template>
  <AppDialog
    v-model:open="open"
    :label="t('projects.create.title')"
  >
    <form
      id="create-project"
      class="wa-stack wa-gap-m"
      @submit.prevent="submit"
    >
      <FormInput
        v-model="state.name"
        name="name"
        :label="t('projects.fields.name')"
        :error="errors.name"
        autofocus
        required
      />

      <FormSelect
        v-model="state.templateId"
        name="templateId"
        :items="templateItems"
        :label="t('projects.create.template')"
        :hint="t('projects.create.templateHint')"
        :error="errors.templateId"
      />
      <div
        v-if="template"
        class="create-template wa-stack wa-gap-xs"
      >
        <TaskLabels :labels="template.labels.map((label, position) => ({ id: label.key, name: label.name, color: label.color, position }))" />
        <p class="create-template-note">
          {{ template.outline.length ? outlineSize(template.outline, (key, count) => t(key, { n: count }, count)) : t('templates.noOutline') }}
        </p>
        <p
          v-if="fallbacks"
          class="create-template-note"
        >
          {{ t('projects.create.templateFallback', { count: fallbacks, language: t(`labels.languages.${state.locale}`) }, fallbacks) }}
        </p>
      </div>

      <FormField
        :label="t('projects.fields.description')"
        :hint="template && isEmptyDocument(state.description) ? t('projects.create.templateDescription') : undefined"
        :error="errors.description"
      >
        <RichTextEditor
          v-model="state.description"
          :placeholder="t('item.fields.descriptionPlaceholder')"
        />
      </FormField>

      <FormField
        :label="t('item.fields.icon')"
        :hint="t('projects.fields.iconHint')"
        :error="errors.icon"
      >
        <IconPicker
          v-model="state.icon"
          fallback="folder"
        />
      </FormField>

      <FormSelect
        v-model="state.locale"
        name="locale"
        :items="locales"
        :label="t('projects.fields.locale')"
        :hint="t('projects.fields.localeHint')"
        :error="errors.locale"
      />

      <FormField
        :label="t('projects.create.members')"
        :hint="t('projects.create.membersHint')"
      >
        <div class="wa-stack wa-gap-s">
          <ul
            v-if="creatorRole || members.length"
            class="create-members wa-list-plain"
          >
            <li
              v-if="creatorRole && viewer"
              class="create-member"
            >
              <UserAvatar
                :name="viewer.name"
                :src="viewer.avatarUrl"
                size="xs"
              />
              <span class="create-member-name">{{ viewer.name }} <span class="create-member-quiet">({{ t('settings.members.you') }})</span></span>
              <wa-badge
                variant="neutral"
                appearance="outlined"
              >
                {{ roleName(creatorRole) }}
              </wa-badge>
            </li>
            <li
              v-for="(member, index) in members"
              :key="member.userId"
              class="create-member"
            >
              <UserAvatar
                :name="member.name"
                :src="member.avatarUrl"
                :is-agent="member.isAgent"
                size="xs"
              />
              <span class="create-member-name">{{ member.name }}</span>
              <FormSelect
                v-model="member.role"
                :items="listRoleItems(member)"
                :disabled="!!member.isAgent"
                :label="t('settings.members.roleOf', { name: member.name })"
                :error="memberError(index)"
                hide-label
                class="create-member-role"
              />
              <wa-button
                appearance="plain"
                variant="neutral"
                size="s"
                @click="removeMember(member.userId)"
              >
                <wa-icon
                  name="user-minus"
                  :label="t('settings.members.remove', { name: member.name })"
                ></wa-icon>
              </wa-button>
            </li>
          </ul>

          <div class="create-members-add">
            <ProjectMemberAddFields
              v-model:user-id="person"
              v-model:role="personRole"
              :groups="personGroups"
              :role-items="personRoleItems"
              :is-agent="personIsAgent"
            />
            <wa-button
              appearance="outlined"
              variant="neutral"
              :disabled="!person"
              @click="addMember"
            >
              <wa-icon
                slot="start"
                name="user-plus"
              ></wa-icon>
              {{ t('settings.members.add') }}
            </wa-button>
          </div>
        </div>
      </FormField>
    </form>

    <template #footer>
      <wa-button
        appearance="plain"
        variant="neutral"
        class="create-from-file"
        @click="startFromFile"
      >
        <wa-icon
          slot="start"
          name="file-import"
        ></wa-icon>
        {{ t('projects.create.fromFile') }}
      </wa-button>
      <wa-button
        appearance="plain"
        variant="neutral"
        @click="open = false"
      >
        {{ t('common.cancel') }}
      </wa-button>
      <wa-button
        type="submit"
        form="create-project"
        variant="brand"
        :loading="pending"
      >
        {{ t('projects.create.submit') }}
      </wa-button>
    </template>
  </AppDialog>

  <PlanerImportModal
    v-model:open="fromFile"
    @done="onFileImported"
  />
</template>

<style scoped>
.create-from-file {
  margin-inline-end: auto;
}

.create-template-note {
  margin: 0;
  color: var(--wa-color-text-quiet);
  font-size: var(--wa-font-size-s);
}

.create-members {
  margin: 0;
  padding: 0;
  border: var(--wa-border-width-s) var(--wa-border-style) var(--wa-color-surface-border);
  border-radius: var(--wa-border-radius-m);
}

.create-member {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: var(--wa-space-s);
  padding: var(--wa-space-xs) var(--wa-space-s);
}

.create-member + .create-member {
  border-block-start: var(--wa-border-width-s) var(--wa-border-style) var(--wa-color-surface-border);
}

.create-member-name {
  flex: 1;
  min-inline-size: 0;
}

.create-member-quiet {
  color: var(--wa-color-text-quiet);
  font-size: var(--wa-font-size-s);
}

.create-member-role {
  inline-size: 12rem;
}

.create-members-add {
  --member-add-role-width: 12rem;

  display: flex;
  flex-wrap: wrap;
  align-items: flex-end;
  gap: var(--wa-space-s);
}
</style>
