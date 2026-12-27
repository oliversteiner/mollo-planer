import { mkdirSync } from 'node:fs'
import { expect, test, type Page } from '@playwright/test'
import { FRONTEND_URL } from './support/environment'
import { enterCode, freshTotp, login, PASSWORD, TOTP_SECRET, unexpected, watch } from './support/helpers'

/**
 * Which build runs (Auftrag 96 D): one line in the sidebar (version, MCP, build in a tooltip), the version page shows the build and copies the whole
 * identifier, the status page shows frontend and backend. With ABNAHME_DIR set, the screenshots for the acceptance go
 * there (de, en, narrow 390); they never go into git.
 */
const shots = process.env.ABNAHME_DIR

async function signIn(page: Page): Promise<void> {
  await login(page, 'admin@e2e.test', PASSWORD)
  await enterCode(page, await freshTotp(TOTP_SECRET))
  await expect(page).toHaveURL(/\/$/)
}

async function shot(page: Page, name: string): Promise<void> {
  if (!shots) return
  mkdirSync(shots, { recursive: true })
  await page.screenshot({ path: `${shots}/${name}.png`, fullPage: false })
}

test('the sidebar is one line, the tooltip shows the build, the version page copies the identifier', async ({ page, context }) => {
  const watched = watch(page)
  await context.grantPermissions(['clipboard-read', 'clipboard-write'])
  await signIn(page)

  // One line: version left, MCP right; no copy button in the sidebar any more.
  const meta = page.locator('.app-meta')
  await expect(meta.locator('.app-version')).toBeVisible()
  await expect(meta.locator('.app-mcp-link')).toBeVisible()
  await expect(page.locator('[data-zen="hide"] [data-help="system.copyBuild"]')).toHaveCount(0)
  const [versionBox, mcpBox] = await Promise.all([meta.locator('.app-version').boundingBox(), meta.locator('.app-mcp-link').boundingBox()])
  expect(Math.abs((versionBox?.y ?? 0) - (mcpBox?.y ?? 99))).toBeLessThan(20)
  await shot(page, 'de-seitenleiste')

  await meta.locator('.app-version').hover()
  await expect(page.locator('.app-version-details').filter({ hasText: /Build dev · [0-9a-f]{7}/ })).toBeVisible()
  await shot(page, 'de-tooltip')

  await meta.locator('.app-version').click()
  await expect(page).toHaveURL(/\/system\/version$/)
  await expect(page.locator('.installation').getByText(/^Build dev · [0-9a-f]{7}(-dirty)?$/)).toBeVisible()
  await page.locator('[data-help="system.copyBuild"]').click()
  await expect(page.locator('wa-toast-item', { hasText: 'Build kopiert.' })).toBeVisible()
  const copied = await page.evaluate(() => navigator.clipboard.readText())
  expect(copied).toMatch(/^\d+\.\d+ · Build dev · [0-9a-f]{7}(-dirty)?$/)
  await shot(page, 'de-versionsseite')

  expect(unexpected(watched)).toEqual([])
})

test('narrow view: the drawer opens, the version leads to the version page with the build', async ({ page, context }) => {
  await signIn(page)
  await page.setViewportSize({ width: 390, height: 844 })
  await page.reload()
  await page.getByRole('button', { name: /Navigation|Menü|Menu/i }).first().click()
  await expect(page.locator('.app-meta')).toBeVisible()
  await page.waitForTimeout(600) // the drawer slides in
  await shot(page, 'de-schmal-390-schublade')
  await page.locator('.app-meta .app-version').click()
  await expect(page).toHaveURL(/\/system\/version$/)
  await expect(page.locator('.installation').getByText(/^Build dev · [0-9a-f]{7}/)).toBeVisible()
  await shot(page, 'de-schmal-390-versionsseite')

  await page.setViewportSize({ width: 1280, height: 800 })
  await context.addCookies([{ name: 'locale', value: 'en', url: FRONTEND_URL }])
  await page.reload()
  await expect(page.locator('.installation').getByText('This installation')).toBeVisible()
  await shot(page, 'en-versionsseite')
})

test('the status page shows frontend and backend with their build, in German and English', async ({ page, context }) => {
  await signIn(page)
  await page.goto('/system/status')
  await expect(page.getByText('Frontend', { exact: true })).toBeVisible()
  await expect(page.locator('main').getByText(/^Build dev · [0-9a-f]{7}/)).toHaveCount(2)
  await expect(page.getByText('verschiedenen Ständen')).toHaveCount(0)
  await shot(page, 'de-systemstatus')

  await page.setViewportSize({ width: 390, height: 844 })
  await shot(page, 'de-systemstatus-schmal-390')

  // English: the word stays «Build» (Mollo glossary).
  await page.setViewportSize({ width: 1280, height: 800 })
  await context.addCookies([{ name: 'locale', value: 'en', url: FRONTEND_URL }])
  await page.reload()
  await expect(page.getByText('System status').first()).toBeVisible()
  await expect(page.locator('main').getByText(/^Build dev · [0-9a-f]{7}/)).toHaveCount(2)
  await shot(page, 'en-systemstatus')
})
