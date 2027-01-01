import { mkdirSync } from 'node:fs'
import { join } from 'node:path'
import { expect, test } from '@playwright/test'
import type { Page } from '@playwright/test'
import { artisan, enterCode, freshTotp, login, PASSWORD, resetThrottles, TOTP_SECRET } from './support/helpers'

/**
 * Auftrag 153, findings of the visual check of 26.12.: the track of a spinner is seen on every surface (3:1), the key of a
 * label is not written with a capital letter by the keyboard of an iPad, and the guide for tokens does not take WSL 2 for
 * granted on Windows. Screenshots (R1) go to next-work/abnahme/153 of the main working copy, never into Git.
 */
const SCREENSHOT_DIR = process.env.SCREENSHOTS_DIR ?? join(process.cwd(), '..', 'next-work', 'abnahme', '153')

async function screenshot(page: Page, name: string): Promise<void> {
  mkdirSync(SCREENSHOT_DIR, { recursive: true })
  await page.screenshot({ path: join(SCREENSHOT_DIR, `${name}.png`) })
}

async function signIn(page: Page): Promise<void> {
  resetThrottles()
  await login(page, 'admin@e2e.test', PASSWORD)
  await expect(page.getByRole('heading', { name: 'Zweiter Faktor' })).toBeVisible()
  await enterCode(page, await freshTotp(TOTP_SECRET))
  await expect(page).toHaveURL(/\/$/)
}

/** The contrast of the track and of the arc against the surface behind the spinner, and of the arc against the track. */
function contrasts(page: Page): Promise<{ track: number, arcOnTrack: number }> {
  return page.locator('.loading-state wa-spinner').first().evaluate((spinner) => {
    const canvas = document.createElement('canvas').getContext('2d', { willReadFrequently: true })!
    const luminance = (color: string) => {
      canvas.fillStyle = color
      canvas.fillRect(0, 0, 1, 1)
      const [r, g, b] = [...canvas.getImageData(0, 0, 1, 1).data].map(value => value / 255).map(value => (value <= 0.04045 ? value / 12.92 : ((value + 0.055) / 1.055) ** 2.4))

      return 0.2126 * r! + 0.7152 * g! + 0.0722 * b!
    }
    const ratio = (a: number, b: number) => (Math.max(a, b) + 0.05) / (Math.min(a, b) + 0.05)
    const resolved = (name: string) => {
      const probe = document.createElement('i')
      probe.style.color = `var(${name})`
      spinner.shadowRoot!.append(probe)
      const color = getComputedStyle(probe).color
      probe.remove()

      return luminance(color)
    }
    let surface: Element | null = spinner

    while (surface && ['rgba(0, 0, 0, 0)', 'transparent'].includes(getComputedStyle(surface).backgroundColor)) {
      surface = surface.assignedSlot ?? surface.parentElement ?? (surface.getRootNode() as ShadowRoot).host ?? null
    }

    const [track, arc, behind] = [resolved('--track-color'), resolved('--indicator-color'), luminance(getComputedStyle(surface!).backgroundColor)]

    return { track: ratio(track, behind), arcOnTrack: ratio(arc, track) }
  })
}

test('the track of the spinner is seen: board, dashboard, task, light and dark', async ({ page }) => {
  test.setTimeout(180_000)
  await signIn(page)
  const task = artisan('tinker', '--execute=echo "ID:".App\\Models\\Task::whereHas("todo.milestone", fn ($q) => $q->where("project_id", 1))->first()->id;').match(/ID:(\d+)/)![1]!
  const places: [string, string, RegExp][] = [
    ['kanban', '/projects/1/kanban', /kanban/i],
    ['dashboard', '/', /dashboard/i],
    ['task', `/projects/1/kanban?task=${task}`, /^task/i]
  ]

  for (const [name, url, held] of places) {
    // The answer with the content never comes: the spinner stays.
    await page.route('**/api', async (route) => {
      const operation = (route.request().postDataJSON() as { operationName?: string } | null)?.operationName ?? ''

      if (!held.test(operation)) {
        await route.fallback()
      }
    })

    for (const scheme of ['light', 'dark'] as const) {
      await page.emulateMedia({ colorScheme: scheme })

      for (const width of [1280, 390]) {
        await page.setViewportSize({ width, height: 800 })
        await page.goto(url)
        await expect(page.locator('.loading-state wa-spinner').first()).toBeVisible()
        const measured = await contrasts(page)
        console.log(`SPINNER ${name} ${scheme} ${width} ${JSON.stringify(measured)}`)
        expect(measured.track, `${name} ${scheme}: track against the surface`).toBeGreaterThanOrEqual(3)
        expect(measured.arcOnTrack, `${name} ${scheme}: arc against the track`).toBeGreaterThanOrEqual(3)
        await screenshot(page, `de-${scheme === 'light' ? 'hell' : 'dunkel'}-${name}-${width}`)

        if (width === 1280 && name === 'kanban') {
          // For comparison: the colours of Web Awesome, as they were before.
          const before = await page.addStyleTag({ content: 'wa-spinner { --track-color: var(--wa-color-neutral-fill-normal) !important; --indicator-color: var(--wa-color-brand-fill-loud) !important }' })
          await screenshot(page, `de-${scheme === 'light' ? 'hell' : 'dunkel'}-${name}-vorher`)
          await before.evaluate(element => (element as Element).remove())
        }
      }
    }

    await page.unrouteAll({ behavior: 'ignoreErrors' })
  }
})

test('the key of a label: no capital letter, no correction, no spelling', async ({ page }) => {
  await signIn(page)
  await page.goto('/projects/1/settings')
  await page.getByRole('button', { name: 'Labels bearbeiten' }).first().click()
  const dialog = page.locator('wa-dialog[open]')
  await dialog.getByRole('button', { name: 'Label hinzufügen' }).click()
  const key = dialog.locator('wa-input.label-row-key input').last()

  await expect(key).toHaveAttribute('autocapitalize', 'off')
  await expect(key).toHaveAttribute('autocorrect', 'off')
  await expect(key).toHaveAttribute('spellcheck', 'false')
})

test('the guide for tokens on Windows: the note first, no tab chosen, the tabs still open', async ({ browser }) => {
  test.setTimeout(120_000)
  const context = await browser.newContext({ locale: 'de-CH', userAgent: 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/140.0.0.0 Safari/537.36' })
  const page = await context.newPage()

  try {
    await signIn(page)
    const agent = artisan('tinker', '--execute=echo "ID:".App\\Models\\User::factory()->agent()->create(["name" => "Kim Windows"])->id;').match(/ID:(\d+)/)![1]!

    for (const language of ['de', 'en'] as const) {
      await context.addCookies([{ name: 'locale', value: language, url: page.url() }])
      await page.goto(`/admin/agents/${agent}#zugaenge`)
      // The same address with a hash does not load again by itself: the language would stay.
      await page.reload()
      const guide = page.locator('[data-help="agent.storeToken"]')
      await guide.getByRole('button', { name: language === 'de' ? 'Token im Schlüsselbund ablegen' : 'Store this token in your keychain' }).click()
      const note = guide.getByText(language === 'de' ? 'Für Windows gibt es noch keinen eigenen Befehl.' : 'There is no command for Windows itself yet.')

      await expect(note).toHaveCount(1)
      await expect(note).toBeVisible()
      await expect(guide.locator('wa-tab-panel[active]')).toHaveCount(0)
      expect((await note.boundingBox())!.y).toBeLessThan((await guide.locator('wa-tab').first().boundingBox())!.y)
      await guide.scrollIntoViewIfNeeded()
      await screenshot(page, `${language}-windows-hinweis`)
    }

    // A tab still opens when it is chosen.
    await page.locator('[data-help="agent.storeToken"] wa-tab').nth(2).click()
    await expect(page.locator('[data-help="agent.storeToken"] wa-tab-panel[active]')).toHaveCount(1)
  } finally {
    await context.close()
  }
})
