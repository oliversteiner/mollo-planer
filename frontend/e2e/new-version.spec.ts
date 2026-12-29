import { mkdirSync } from 'node:fs'
import { tmpdir } from 'node:os'
import { join } from 'node:path'
import type { Page } from '@playwright/test'
import { expect, test } from '@playwright/test'
import { enterCode, freshTotp, login, PASSWORD, resetThrottles, TOTP_SECRET } from './support/helpers'

/**
 * Auftrag 115 B: a window that stays open learns that the server has a newer build. build.json is swapped here.
 * Screenshots (R1) go to SCREENSHOTS_DIR, never into the repository.
 */
const SHOTS = process.env.SCREENSHOTS_DIR ?? join(tmpdir(), 'mollo-planer-new-version')

const answer = (build: string) => ({ json: { version: '1.1', build, sha: 'a'.repeat(40), shortSha: 'aaaaaaa', builtAt: '2026-11-02T08:00:00.000Z', ref: null, environment: 'local' } })

async function comeBack(page: Page): Promise<void> {
  await page.evaluate(() => document.dispatchEvent(new Event('visibilitychange')))
}

/** Signs in and waits until the tab knows its own build. */
async function signIn(page: Page): Promise<void> {
  const loaded = page.waitForResponse('**/build.json')
  await login(page, 'admin@e2e.test', PASSWORD)
  await enterCode(page, await freshTotp(TOTP_SECRET))
  await expect(page).toHaveURL(/\/$/)
  await loaded
  await page.waitForLoadState('networkidle')
}

test.setTimeout(120_000)

test('a notice appears, never a reload by itself; «Neu laden» reloads', async ({ page }) => {
  let build = '412'
  await page.route('**/build.json', route => route.fulfill(answer(build)))
  resetThrottles()
  await signIn(page)

  const notice = page.locator('.new-version')
  const announced = page.getByRole('status').filter({ hasText: 'Es gibt eine neue Version.' })
  await comeBack(page)
  await expect(notice).toHaveCount(0)

  build = '413'
  // The server is asked at most every 10 minutes: the clock moves on.
  await page.clock.install()
  await page.clock.fastForward('11:00')
  await comeBack(page)
  await expect(notice).toBeVisible()
  await expect(notice).toContainText('Es gibt eine neue Version.')
  await expect(announced).toHaveCount(1)

  await page.evaluate(() => Object.assign(window, { stillHere: true }))
  mkdirSync(SHOTS, { recursive: true })
  await page.screenshot({ path: join(SHOTS, 'neue-version.png') })
  await page.setViewportSize({ width: 390, height: 800 })
  await page.emulateMedia({ colorScheme: 'dark' })
  await page.screenshot({ path: join(SHOTS, 'neue-version-schmal-dunkel.png') })
  expect(await page.evaluate(() => (window as unknown as { stillHere?: boolean }).stillHere)).toBe(true)

  await page.getByRole('button', { name: 'Neu laden' }).click()
  await expect.poll(() => page.evaluate(() => (window as unknown as { stillHere?: boolean }).stillHere)).toBeUndefined()
  await expect(notice).toHaveCount(0)
})

test('an error answer of build.json shows nothing', async ({ page }) => {
  let fail = false
  await page.route('**/build.json', route => fail ? route.fulfill({ status: 404, body: 'gone' }) : route.fulfill(answer('412')))
  resetThrottles()
  await signIn(page)

  fail = true
  const asked = page.waitForResponse('**/build.json')
  await comeBack(page)
  await asked
  await expect(page.getByText('Es gibt eine neue Version.')).toHaveCount(0)
})
