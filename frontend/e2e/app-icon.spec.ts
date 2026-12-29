import { mkdirSync } from 'node:fs'
import { join } from 'node:path'
import { expect, test } from '@playwright/test'
import type { Page } from '@playwright/test'
import { enterCode, freshTotp, login, PASSWORD, resetThrottles, TOTP_SECRET } from './support/helpers'

/**
 * App icon and task symbol (Auftrag 108): icons, manifest and bar colour are in the page head, the manifest and the icons
 * are served as files (also without login), and the task symbol is list-check. Screenshots for the review (R1) go to
 * next-work/abnahme/108, never into Git.
 */
const SCREENSHOT_DIR = process.env.SCREENSHOTS_DIR ?? join(process.cwd(), '..', 'next-work', 'abnahme', '108')

async function screenshot(page: Page, name: string): Promise<void> {
  mkdirSync(SCREENSHOT_DIR, { recursive: true })
  await page.screenshot({ path: join(SCREENSHOT_DIR, `${name}.png`) })
}

test('app icon: head, manifest and files, also on the login page', async ({ page, request }) => {
  await page.goto('/login')
  await expect(page.locator('link[rel="manifest"]')).toHaveAttribute('href', '/site.webmanifest')
  await expect(page.locator('link[rel="apple-touch-icon"]')).toHaveAttribute('href', '/apple-touch-icon.png')
  await expect(page.locator('link[rel="icon"][type="image/svg+xml"]')).toHaveAttribute('href', '/favicon.svg')
  await expect(page.locator('meta[name="theme-color"]')).toHaveCount(2)

  const manifest = await request.get('/site.webmanifest')

  expect(manifest.ok()).toBe(true)
  const json = await manifest.json()

  expect(json.name).toBe('Mollo Planer')
  expect(json.icons).toHaveLength(3)

  // Chrome reads the manifest without complaints (DevTools «Application → Manifest»).
  const devtools = await page.context().newCDPSession(page)
  const { errors } = await devtools.send('Page.getAppManifest')
  expect(errors).toEqual([])

  for (const file of ['/favicon.ico', '/favicon.svg', '/apple-touch-icon.png', '/icon-192.png', '/icon-512.png', '/icon-512-maskable.png']) {
    const response = await request.get(file)

    expect(response.ok(), file).toBe(true)
    expect(response.headers()['content-type'], file).not.toContain('text/html')
  }
})

test('task symbol: list-check on «Meine Tasks», dashboard and kanban card', async ({ page }) => {
  test.setTimeout(120_000)
  resetThrottles()
  await login(page, 'admin@e2e.test', PASSWORD)
  await enterCode(page, await freshTotp(TOTP_SECRET))
  await expect(page).toHaveURL(/\/$/)
  await screenshot(page, 'de-dashboard-hell')

  await page.goto('/my-tasks')
  await expect(page.locator('wa-icon[name="list-check"]').first()).toBeVisible()
  await expect(page.locator('wa-icon[name="square-check"]')).toHaveCount(0)
  await screenshot(page, 'de-meine-tasks-hell')

  await page.goto('/projects/1/kanban')
  await expect(page.locator('wa-icon[name="list-check"]').first()).toBeVisible()
  await screenshot(page, 'de-kanban-hell')

  await page.emulateMedia({ colorScheme: 'dark' })
  await page.goto('/my-tasks')
  await expect(page.locator('wa-icon[name="list-check"]').first()).toBeVisible()
  await screenshot(page, 'de-meine-tasks-dunkel')
})
