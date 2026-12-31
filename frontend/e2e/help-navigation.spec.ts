import { mkdirSync } from 'node:fs'
import { tmpdir } from 'node:os'
import { join } from 'node:path'
import type { Page } from '@playwright/test'
import { expect, test } from '@playwright/test'
import { enterCode, freshTotp, login, PASSWORD, resetThrottles, TOTP_SECRET } from './support/helpers'

/**
 * The navigation of the help (Auftrag 66 E), Zen on the help (G6), the command palette in Zen (D) and the quiet line for
 * a missing right (M5). Test data only. Screenshots (R1) go to SCREENSHOTS_DIR, never into the repository.
 */
const SHOTS = process.env.SCREENSHOTS_DIR ?? join(tmpdir(), 'mollo-planer-help')

async function signIn(page: Page, email: string): Promise<void> {
  resetThrottles()
  await login(page, email, PASSWORD)
  await expect(page.getByRole('heading', { name: 'Zweiter Faktor' })).toBeVisible()
  await enterCode(page, await freshTotp(TOTP_SECRET))
  await expect(page).toHaveURL(/\/$/)
}

async function shot(page: Page, name: string): Promise<void> {
  mkdirSync(SHOTS, { recursive: true })
  await page.addStyleTag({ content: '#nuxt-devtools-anchor { display: none !important; }' })
  await page.waitForTimeout(400)
  await page.screenshot({ path: join(SHOTS, `${name}.png`) })
}

/** Where the bar is in the window at the top, on the way and at the end of the chapter: always the same place (Auftrag 92). */
async function expectBarStays(page: Page, name: string): Promise<void> {
  const height = page.viewportSize()!.height

  for (const [part, at] of [['oben', 0], ['mitte', 0.5], ['fast-unten', 0.97], ['ende', 1]] as const) {
    await page.evaluate(share => window.scrollTo({ top: (document.documentElement.scrollHeight - window.innerHeight) * share, behavior: 'instant' }), at)
    await expect.poll(async () => {
      const box = (await page.locator('.help-nav').boundingBox())!

      return Math.round(box.y + box.height)
    }, { message: `${name}, ${part}` }).toBe(height)
    if (part !== 'fast-unten') {
      await shot(page, `${name}-${part}`)
    }
  }

  // At the end the bar covers nothing of the text.
  const text = (await page.locator('.help-chapter').boundingBox())!
  expect(text.y + text.height, name).toBeLessThanOrEqual((await page.locator('.help-nav').boundingBox())!.y)
}

test.describe('help navigation', () => {
  test.setTimeout(120_000)

  test('the bar stays at the bottom of the window: wide, narrow, Zen, a short chapter; pictures keep their room', async ({ page }) => {
    await signIn(page, 'admin@e2e.test')

    // The pictures come late: the text below them must not move when they do.
    let release = (): void => {}
    const held = new Promise<void>((resolve) => {
      release = resolve
    })
    await page.route('**/help-images/**', async (route) => {
      await held
      await route.continue()
    })
    await page.goto('/help/task-anlegen')
    await expect(page.locator('.help-image').first()).toBeAttached()
    const chapterHeight = async () => (await page.locator('.help-chapter').boundingBox())!.height
    await page.evaluate(() => document.querySelectorAll('.help-image').forEach(image => image.setAttribute('loading', 'eager')))
    await page.evaluate(() => document.fonts.ready)
    const before = await chapterHeight()
    release()
    await expect.poll(() => page.evaluate(() => [...document.querySelectorAll<HTMLImageElement>('.help-image')].every(image => image.naturalWidth > 0))).toBe(true)
    expect(Math.abs(await chapterHeight() - before)).toBeLessThanOrEqual(1)

    await expectBarStays(page, 'de-breit')
    await page.setViewportSize({ width: 390, height: 844 })
    await expectBarStays(page, 'de-schmal-390')

    // A window higher than the chapter: the bar is at the bottom of the window, not below the text.
    await page.setViewportSize({ width: 1280, height: 3600 })
    await expectBarStays(page, 'de-kurzes-kapitel')

    await page.setViewportSize({ width: 1280, height: 720 })
    await page.getByRole('button', { name: 'Zen starten', exact: true }).click()
    await expect(page.locator('.help-aside')).toBeHidden()
    await expectBarStays(page, 'de-zen')

    // With the keyboard: the button that gets the focus is above the bar, not behind it (WCAG 2.4.11).
    for (const button of await page.locator('[data-copy-prompt]').all()) {
      const top = (await button.boundingBox())!.y + await page.evaluate(() => window.scrollY)
      await page.evaluate(y => window.scrollTo({ top: y - window.innerHeight + 50, behavior: 'instant' }), top)
      await button.evaluate((element: HTMLElement) => element.focus())
      await expect.poll(async () => {
        const box = (await button.boundingBox())!

        return box.y + box.height <= (await page.locator('.help-nav').boundingBox())!.y
      }).toBe(true)
    }
  })

  test('previous and next over the areas, the ends, the contents with the focus on the chapter', async ({ page }) => {
    await signIn(page, 'admin@e2e.test')
    await page.goto('/help/task-anlegen')
    await expect(page.getByRole('heading', { name: 'Task anlegen und bearbeiten', level: 1 })).toBeVisible()

    // Wide: the contents are a column next to the text.
    await expect(page.locator('.help-aside .help-toc-link[aria-current="page"]')).toHaveText('Task anlegen und bearbeiten')
    await shot(page, 'de-breit-kapitel')

    await page.locator('#help-next').click()
    await expect(page).toHaveURL(/\/help\/agenten$/)
    await page.locator('#help-previous').click()
    await expect(page).toHaveURL(/\/help\/task-anlegen$/)

    // The contents open from the bar; the focus is on the chapter and goes back to «Inhalt» with Escape.
    await page.locator('#help-toc').click()
    await expect(page.locator('wa-drawer .help-toc-link[aria-current="page"]')).toBeFocused()
    await shot(page, 'de-inhalt-offen')
    await page.keyboard.press('Escape')
    await expect(page.locator('#help-toc')).toBeFocused()

    // The last chapter is the appendix; it has no «next».
    await page.goto('/help/anhang-schreibregeln')
    await expect(page.getByRole('heading', { name: 'Schreibregeln', level: 1 })).toBeVisible()
    await expect(page.locator('#help-next')).toHaveCount(0)
    await expect(page.locator('#help-previous')).toBeVisible()
    await shot(page, 'de-letztes-kapitel')

    // The first chapter has no «previous».
    await page.goto('/help/anmelden')
    await expect(page.getByRole('heading', { name: 'Anmelden und angemeldet bleiben', level: 1 })).toBeVisible()
    await expect(page.locator('#help-previous')).toHaveCount(0)
    await expect(page.locator('#help-next')).toBeVisible()
  })

  test('Zen stays on the help, the bar stays, the column goes; the palette has a row of its own', async ({ page }) => {
    await signIn(page, 'admin@e2e.test')
    await page.goto('/help/task-anlegen')
    await expect(page.getByRole('heading', { name: 'Task anlegen und bearbeiten', level: 1 })).toBeVisible()

    const normalWidth = (await page.locator('.help-chapter').boundingBox())!.width

    await page.getByRole('button', { name: 'Zen starten', exact: true }).click()
    await expect(page).toHaveURL(/\/help\/task-anlegen$/)
    // The text keeps the reading width in Zen: it does not sit in the (hidden) column of the contents.
    await expect.poll(async () => (await page.locator('.help-chapter').boundingBox())!.width).toBeGreaterThanOrEqual(Math.min(normalWidth, 600))
    await expect(page.locator('.help-nav')).toBeVisible()
    await expect(page.locator('#help-toc')).toBeVisible()
    await expect(page.locator('.help-aside')).toBeHidden()
    await shot(page, 'de-zen-kapitel')

    await page.keyboard.press('Control+k')
    const row = page.locator('.command-zen-row .command-item')
    await expect(row).toHaveText(['Zen-Ansicht verlassen', 'Stimmung'])
    await shot(page, 'de-zen-palette')
    await page.keyboard.press('Escape')

    await page.locator('#help-toc').click()
    await expect(page.locator('wa-drawer .help-toc-link[aria-current="page"]')).toBeVisible()
    await shot(page, 'de-zen-inhalt')
  })

  test('narrow window: direction and shortened title, the whole title in the label', async ({ page }) => {
    await page.setViewportSize({ width: 390, height: 844 })
    await signIn(page, 'admin@e2e.test')
    await page.goto('/help/tasks-ueber-mcp')
    await expect(page.locator('.help-nav')).toBeVisible()
    await expect(page.locator('.help-aside')).toBeHidden()
    await expect(page.locator('#help-next')).toHaveAttribute('aria-label', /^Nächstes Kapitel: /)
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth)).toBe(true)

    // Arrows, titles and «Inhalt» are all inside the bar and inside the screen; «Inhalt» is reachable.
    const bar = (await page.locator('.help-nav').boundingBox())!
    for (const id of ['#help-previous', '#help-toc', '#help-next']) {
      const box = (await page.locator(id).boundingBox())!

      expect(box.x, id).toBeGreaterThanOrEqual(bar.x)
      expect(box.x + box.width, id).toBeLessThanOrEqual(bar.x + bar.width + 1)
      expect(box.x + box.width, id).toBeLessThanOrEqual(390)
    }
    await page.locator('#help-toc').click()
    await expect(page.locator('wa-drawer .help-toc-link[aria-current="page"]')).toBeVisible()
    await page.keyboard.press('Escape')
    await shot(page, 'de-schmal-390')
  })

  test('a missing right is a quiet line with the next step', async ({ page }) => {
    await signIn(page, 'member@e2e.test')
    await page.goto('/help/agenten')
    await expect(page.locator('.help-right')).toContainText('Frag eine Admin-Person.')
    await shot(page, 'de-recht-fehlt')
  })
})
