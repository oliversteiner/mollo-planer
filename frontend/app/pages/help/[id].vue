<script setup lang="ts">
import { copyToClipboard } from '~/utils/share'
import { helpAnchor, isSystemRight, isUserRight, manualChapters, rightEnum } from '~/utils/manual'
import { isManualLink } from '~/utils/rich-text'

/**
 * One chapter of the manual (Auftrag 54): purpose, steps (with pictures, which a switch hides for all chapters and the
 * browser remembers), good to know, and the example prompts to copy. A chapter whose right the person lacks stays
 * readable and says which right it needs.
 */
const { t, locale } = useI18n()
const route = useRoute()
const toast = useToast()
const { can } = useViewer()

const chapter = computed(() => manualChapters(locale.value).find(candidate => candidate.id === String(route.params.id)) ?? null)
const showImages = useStoredSwitch('mollo.help.images', true)
/** The switch is only there for a chapter that has pictures (G4). */
const hasImages = computed(() => chapter.value?.steps.some(step => step.images.length > 0) ?? false)

useHead({ title: () => chapter.value?.title ?? t('help.title') })

/** The right the chapter needs, said only when the person lacks it (a system right) or it depends on the project role. */
const rightNote = computed(() => {
  const right = chapter.value?.type === 'appendix' ? '' : chapter.value?.right

  if (!right) {
    return null
  }

  const name = t(`rights.names.${rightEnum(right)}`)

  if (isSystemRight(right)) {
    return can(rightEnum(right)) ? null : t('help.needsRight', { right: name, next: t(isUserRight(right) ? 'help.askUsers' : 'help.askAdmin') })
  }

  return t('help.needsProjectRight', { right: name })
})

const anchorsOf = (section: string) => (chapter.value?.anchors ?? []).filter(anchor => anchor.section === section).map(anchor => anchor.id)

/** A link to another chapter stays in the app; the new tab is left to the browser. */
function followReference(event: MouseEvent): void {
  const href = (event.target as Element).closest?.('a')?.getAttribute('href') ?? ''

  if (isManualLink(href) && !event.metaKey && !event.ctrlKey && !event.shiftKey && !event.altKey && event.button === 0) {
    event.preventDefault()
    // The address stays the same when the step was already the target: then only the way back to it is wanted.
    void (href === route.fullPath ? focusAnchor() : navigateTo(href))
  }
}

/**
 * With an anchor in the address (helpLink) the step comes into view, also when the page is opened with it: then the router
 * looks for it before the chapter is there. The focus goes there too, so that the keyboard and a screen reader go on from it.
 */
async function focusAnchor(): Promise<void> {
  await nextTick()
  // The texts are drawn by TipTap in the frame after; before that the page is shorter and the step is somewhere else.
  await new Promise(resolve => requestAnimationFrame(() => requestAnimationFrame(resolve)))
  const place = route.hash ? document.getElementById(route.hash.slice(1))?.closest<HTMLElement>('.help-step, section') : null

  if (place) {
    place.tabIndex = -1
    place.focus({ preventScroll: true })
    place.scrollIntoView({ behavior: 'instant', block: 'start' })
  }
}

onMounted(focusAnchor)
watch(() => route.fullPath, focusAnchor)

async function copy(prompt: string): Promise<void> {
  try {
    await copyToClipboard(prompt)
    toast.add({ title: t('help.copied'), color: 'success' })
  } catch {
    toast.add({ title: t('help.copyFailed'), color: 'error' })
  }
}
</script>

<template>
  <PageFrame
    class="help-page"
    :title="chapter?.title ?? t('help.notFound')"
    :breadcrumbs="[{ label: t('help.title'), to: '/help' }, { label: chapter?.title ?? t('help.notFound') }]"
  >
    <template
      v-if="chapter && hasImages"
      #actions
    >
      <FormSwitch
        v-model="showImages"
        :label="t('help.showImages')"
      />
    </template>

    <EmptyState
      v-if="!chapter"
      icon="circle-question"
      :title="t('help.notFound')"
    />
    <div
      v-else
      class="help-layout"
    >
      <!-- The column next to the text on a wide screen; the Zen view has «Inhalt» in the bar instead (data-zen). -->
      <aside
        class="help-aside"
        data-zen="hide"
      >
        <HelpToc :current="chapter.id" />
      </aside>
      <article
        class="help-chapter wa-stack wa-gap-l"
        @click="followReference"
      >
        <!-- A quiet line, not a box at the top (M5). -->
        <p
          v-if="rightNote"
          class="help-right wa-body-s"
        >
          {{ rightNote }}
        </p>

        <span
          v-for="anchor in anchorsOf('body')"
          :id="helpAnchor(anchor)"
          :key="anchor"
          class="help-anchor"
        />
        <RichTextView
          v-if="chapter.body"
          :content="chapter.body"
          profile="manual"
          class="help-appendix"
        />

        <section
          v-if="chapter.purpose"
          class="wa-stack wa-gap-s"
        >
          <h2 class="wa-heading-l help-heading">
            <span
              v-for="anchor in anchorsOf('purpose')"
              :id="helpAnchor(anchor)"
              :key="anchor"
              class="help-anchor"
            />{{ t('help.sections.purpose') }}
          </h2>
          <RichTextView
            :content="chapter.purpose"
            profile="manual"
          />
        </section>

        <section
          v-if="chapter.steps.length"
          class="wa-stack wa-gap-s"
        >
          <h2 class="wa-heading-l help-heading">
            {{ t('help.sections.steps') }}
          </h2>
          <ol class="help-steps">
            <li
              v-for="(step, index) in chapter.steps"
              :key="index"
              class="help-step"
            >
              <div class="help-step-body">
                <span
                  v-for="anchor in step.anchors"
                  :id="helpAnchor(anchor)"
                  :key="anchor"
                  class="help-anchor"
                />
                <RichTextView
                  :content="step.doc"
                  profile="manual"
                />
                <template v-if="showImages">
                  <img
                    v-for="image in step.images"
                    :key="image.src"
                    :src="image.src"
                    :alt="image.alt"
                    :width="image.width"
                    :height="image.height"
                    class="help-image"
                    loading="lazy"
                  >
                </template>
              </div>
            </li>
          </ol>
        </section>

        <section
          v-if="chapter.notes"
          class="wa-stack wa-gap-s"
        >
          <h2 class="wa-heading-l help-heading">
            <span
              v-for="anchor in anchorsOf('notes')"
              :id="helpAnchor(anchor)"
              :key="anchor"
              class="help-anchor"
            />{{ t('help.sections.notes') }}
          </h2>
          <RichTextView
            :content="chapter.notes"
            profile="manual"
          />
        </section>

        <section
          v-if="chapter.prompts.length"
          class="wa-stack wa-gap-s"
        >
          <h2 class="wa-heading-l help-heading">
            {{ t('help.sections.prompts') }}
          </h2>
          <p
            v-if="chapter.tools.length"
            class="wa-body-s wa-color-text-quiet"
          >
            {{ t('help.tools', { tools: chapter.tools.join(', ') }) }}
          </p>
          <ul class="help-prompts wa-list-plain">
            <li
              v-for="(prompt, index) in chapter.prompts"
              :key="index"
              class="help-prompt"
            >
              <p class="help-prompt-text">
                {{ prompt }}
              </p>
              <wa-button
                size="s"
                appearance="outlined"
                variant="neutral"
                :aria-label="t('help.copyPrompt', { number: index + 1 })"
                data-copy-prompt
                @click="copy(prompt)"
              >
                <wa-icon
                  slot="start"
                  name="copy"
                ></wa-icon>
                {{ t('help.copy') }}
              </wa-button>
            </li>
          </ul>
        </section>
      </article>
    </div>
    <HelpChapterNav
      v-if="chapter"
      :current="chapter.id"
    />
  </PageFrame>
</template>

<style scoped>
/*
 * The bar of the chapter (HelpChapterNav) stays at the bottom of the window (Auftrag 92). A sticky element stays only
 * within its parent: the parent therefore ends with the bar (no padding below it), and a short chapter fills the window.
 */
.help-page {
  display: flex;
  flex-direction: column;
  min-block-size: calc(100dvh - var(--banner-height, 0px) - var(--header-height, 0px) - var(--subheader-height, 0px));
}

.help-page :deep(.page-body) {
  flex: 1;
  padding-block-end: 0;
}

.help-layout {
  display: flex;
  align-items: flex-start;
  gap: var(--wa-space-xl);
  padding-block-end: var(--wa-space-xl);
}

.help-aside {
  display: none;
}

/* A flex row and not two grid columns: where the column is gone (Zen view, data-zen), the text simply keeps the reading width. */
@media (min-width: 64em) {
  .help-aside {
    display: block;
    flex: none;
    inline-size: 16rem;
    position: sticky;
    inset-block-start: var(--wa-space-m);
    max-block-size: calc(100dvh - 8rem);
    overflow-y: auto;
  }
}

.help-chapter {
  flex: 1 1 0;
  min-inline-size: 0;
  max-inline-size: 48rem;
}

/* What gets the focus or is the target of a link does not stay behind the header or the bar at the bottom. On the document, because a margin on wa-button does not reach the button inside it. */
:global(html:has(.help-nav)) {
  scroll-padding-block: calc(var(--wa-space-3xl) + var(--wa-space-m)) 6rem;
}

/* The target of a link to a step or section: takes no room. */
.help-anchor {
  position: absolute;
}

.help-right {
  margin: 0;
  color: var(--wa-color-text-quiet);
}

/* More air above a section title, so the sections can be told apart (M7). */
.help-heading {
  margin-block-start: var(--wa-space-m);
}

.help-steps {
  display: flex;
  flex-direction: column;
  gap: var(--wa-space-m);
  margin: 0;
  padding-inline-start: var(--wa-space-l);
  list-style: decimal;
}

.help-step::marker {
  font-weight: var(--wa-font-weight-semibold);
}

.help-step-body {
  display: flex;
  flex-direction: column;
  gap: var(--wa-space-s);
}

.help-image {
  /* The width of the picture is that of its pixels; padding and border come on top and still fit the column. */
  box-sizing: content-box;
  max-inline-size: calc(100% - 2 * (var(--wa-space-2xs) + var(--wa-border-width-s)));
  block-size: auto;
  padding: var(--wa-space-2xs);
  background: var(--wa-color-surface-default);
  border: var(--wa-border-width-s) var(--wa-border-style) var(--wa-color-neutral-border-normal);
  border-radius: var(--wa-border-radius-m);
  box-shadow: var(--wa-shadow-s);
}

.help-prompts {
  display: flex;
  flex-direction: column;
  gap: var(--wa-space-s);
  margin: 0;
  padding: 0;
}

.help-prompt {
  display: flex;
  align-items: flex-start;
  gap: var(--wa-space-s);
  padding: var(--wa-space-s) var(--wa-space-m);
  border: var(--wa-border-width-s) var(--wa-border-style) var(--wa-color-surface-border);
  border-radius: var(--wa-border-radius-l);
}

.help-prompt-text {
  flex: 1;
  margin: 0;
  white-space: pre-line;
}
</style>
