import { mkdirSync } from 'node:fs'
import { expect, test, type Page } from '@playwright/test'
import { FRONTEND_URL } from './support/environment'
import { enterCode, freshTotp, login, PASSWORD, TOTP_SECRET, unexpected, watch } from './support/helpers'

/**
 * Which build runs (Auftrag 96 D): «Build dev · a1b2c3d» under the version in the sidebar, Kopieren copies the whole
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

test('the sidebar shows the build and copies the identifier', async ({ page, context }) => {
  const watched = watch(page)
  await context.grantPermissions(['clipboard-read', 'clipboard-write'])
  await signIn(page)

  const label = page.locator('.app-build__label')
  await expect(label).toHaveText(/^Build dev · [0-9a-f]{7}(-dirty)?$/)
  await page.locator('[data-help="system.copyBuild"]').click()
  await expect(page.getByText('Build kopiert.')).toBeVisible()
  const copied = await page.evaluate(() => navigator.clipboard.readText())
  expect(copied).toMatch(/^\d+\.\d+ · Build dev · [0-9a-f]{7}(-dirty)?$/)
  await shot(page, 'de-seitenleiste')

  expect(unexpected(watched)).toEqual([])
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
