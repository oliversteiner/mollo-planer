import { buildIdentifier, parseBuildInfo, type BuildInfo } from '~/utils/build-info'

/** The help anchor of the copy action (hilfe.md, section 2); the done event is sent here, not in the click handler. */
export const HELP_COPY_BUILD = 'system.copyBuild'

/**
 * The build of the frontend from /build.json, loaded once per page load (Auftrag 96 D). Fails quietly: then only the
 * version shows, as before.
 */
export function useBuildInfo() {
  const info = useState<BuildInfo | null>('build-info', () => null)
  const loaded = useState<boolean>('build-info-loaded', () => false)
  const { t } = useI18n()
  const toast = useToast()

  async function load(): Promise<void> {
    if (loaded.value || import.meta.server) return
    loaded.value = true
    try {
      info.value = parseBuildInfo(await $fetch<unknown>('/build.json', { cache: 'no-store', timeout: 8000 }))
    } catch {
      info.value = null
    }
  }

  /** Copies «1.1 · Build 412 · a1b2c3d» for an error report. */
  async function copyIdentifier(): Promise<void> {
    if (!info.value) return
    try {
      await navigator.clipboard.writeText(buildIdentifier(info.value, t('build.word')))
    } catch {
      toast.add({ title: t('build.copyFailed'), color: 'error' })
      return
    }
    toast.add({ title: t('build.copied'), color: 'success' })
    window.dispatchEvent(new CustomEvent('help:done', { detail: { id: HELP_COPY_BUILD } }))
  }

  return { info, load, copyIdentifier }
}
