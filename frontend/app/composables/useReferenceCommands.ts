import type { Ref } from 'vue'
import type { CommandSearch } from '#layers/core/app/composables/useCommands'
import { searchHitRoute, searchKindIcon } from '~/utils/refs'

/**
 * A reference in the text of the palette (k-1460, t 123, a pasted commit line) is looked up at once; the hits stand on top,
 * Enter jumps (Auftrag 127 B).
 */
export function useReferenceCommands(query: Ref<string>): CommandSearch {
  const { t } = useI18n()
  const route = useRoute()

  /** The project of the page, so «M13» is limited to its milestones (without one it means every project the person sees). */
  const pageProjectId = computed(() => /^\/projects\/(\d+)/.exec(route.path)?.[1] ?? null)
  const search = useGlobalSearch(query, pageProjectId)

  const hits = computed(() => search.hits.value.map(hit => ({
    id: `hit-${hit.ref}`,
    label: hit.title,
    icon: searchKindIcon(hit.kind),
    group: 'hit',
    ref: hit.ref,
    detail: hit.context || undefined,
    note: [
      hit.status === 'done' ? t('status.DONE') : null,
      hit.trashed ? t('command.inTrash') : null,
      hit.archived ? t('command.archived') : null
    ].filter(Boolean).join(' · ') || undefined,
    help: 'search.open-ref',
    run: async () => {
      await navigateTo(searchHitRoute(hit))
      // The reference was used: the help notes that the step is done (Auftrag 127, anchor search.open-ref).
      window.dispatchEvent(new CustomEvent('help:done', { detail: { id: 'search.open-ref' } }))
    }
  })))

  return {
    hits,
    missing: computed(() => search.missing.value.map(ref => t('command.notFound', { ref }))),
    recognised: computed(() => search.recognised.value.length > 0),
    waiting: search.waiting,
    answered: search.answered
  }
}
