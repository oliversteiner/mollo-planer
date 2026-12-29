import { isNewBuild } from '~/utils/build-info'

/** How often at most the server is asked for its build. */
const INTERVAL_MS = 10 * 60_000

/**
 * Says when a newer version of the app is on the server than the one this tab has loaded (Auftrag 115 B): a window that
 * stays open for days (web app in the Dock) keeps the old JavaScript. Asks when the window comes back, never reloads by
 * itself, and stays silent on any error.
 */
export function useNewVersion() {
  const { info, load } = useBuildInfo()
  const available = useState<boolean>('new-version', () => false)
  let asked = 0

  async function check(): Promise<void> {
    if (document.visibilityState !== 'visible' || available.value || !info.value || Date.now() - asked < INTERVAL_MS) {
      return
    }

    asked = Date.now()

    try {
      available.value = isNewBuild(info.value, await $fetch<unknown>('/build.json', { cache: 'no-store', timeout: 8000 }))
    } catch {
      // Offline or the file is gone for a moment: the next return to the window asks again.
    }
  }

  onMounted(() => {
    void load()
    document.addEventListener('visibilitychange', check)
  })

  onBeforeUnmount(() => document.removeEventListener('visibilitychange', check))

  return { available }
}
