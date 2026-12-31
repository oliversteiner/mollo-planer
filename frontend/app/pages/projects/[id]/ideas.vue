<script setup lang="ts">
/**
 * «Ideen» of a project (Auftrag 90): the same list as Arbeitsplatz > Ideen, fixed to this project. It shows the own
 * ideas of the person and those that members show to the project. Below it a link leads to the tasks with the status
 * idea, which stay with the tasks.
 */
const { t } = useI18n()
const { can: canSystem } = useViewer()
const { projectId, project } = useProject()
const list = ref<{ openDialog: () => void } | null>(null)
</script>

<template>
  <div class="project-ideas wa-stack wa-gap-m">
    <Teleport
      v-if="canSystem('IDEAS_CREATE')"
      to="#page-actions"
      defer
    >
      <wa-button
        variant="brand"
        data-help="idea.create"
        @click="list?.openDialog()"
      >
        <wa-icon
          slot="start"
          name="plus"
        ></wa-icon>
        {{ t('ideas.new') }}
      </wa-button>
    </Teleport>

    <p class="project-ideas-intro">
      {{ t('ideas.introProject') }}
    </p>
    <IdeaList
      ref="list"
      :project-id="projectId"
    />
    <p
      v-if="(project?.ideaTasksCount ?? 0) > 0"
      class="project-ideas-tasks"
    >
      <NuxtLink :to="{ path: `/projects/${projectId}/kanban`, query: { ideas: '1' } }">
        {{ t('ideas.ideaTasks', { count: project?.ideaTasksCount ?? 0 }) }}
      </NuxtLink>
    </p>
  </div>
</template>

<style scoped>
.project-ideas-intro {
  margin: 0;
  color: var(--wa-color-text-quiet);
}

.project-ideas-tasks {
  margin: 0;
}
</style>
