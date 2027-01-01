import { mkdirSync } from 'node:fs'
import { tmpdir } from 'node:os'
import { join } from 'node:path'
import { expect, test } from '@playwright/test'
import { openAdmin } from './support/helpers'

/**
 * The switch «Print page number» of the letterhead settings and the guide with the reserved area (Auftrag 88).
 * Screenshots (R1) go to SCREENSHOTS_DIR, never into the repository.
 */
const SHOTS = process.env.SCREENSHOTS_DIR ?? join(tmpdir(), 'mollo-planer-page-number')

test('the page number is on, can be turned off and stays off; the guide is served', async ({ browser }) => {
  mkdirSync(SHOTS, { recursive: true })
  const { page } = await openAdmin(browser)
  await page.goto('/billing/settings')
  const card = page.locator('wa-card').filter({ has: page.locator('wa-switch[name="printPageNumber"]') })
  const toggle = card.locator('wa-switch[name="printPageNumber"]')

  await expect(toggle).toHaveJSProperty('checked', true)
  const guide = await page.request.get((await card.locator('.letterhead-guide').getAttribute('href'))!)
  expect(guide.headers()['content-type']).toContain('pdf')
  await card.screenshot({ path: join(SHOTS, 'de-einstellungen.png') })

  await toggle.click({ position: { x: 20, y: 12 } })
  await expect(toggle).toHaveJSProperty('checked', false)
  const answer = page.waitForResponse(response => (response.request().postData() ?? '').includes('UpdatePdfFrame'))
  await card.locator('form').getByRole('button', { name: 'Speichern' }).click()
  expect((await (await answer).json()).data?.updatePdfFrame?.printPageNumber).toBe(false)

  await page.reload()
  await expect(toggle).toHaveJSProperty('checked', false)

  // As before for the next test.
  await toggle.click({ position: { x: 20, y: 12 } })
  await card.locator('form').getByRole('button', { name: 'Speichern' }).click()
  await expect(page.getByText('Satzspiegel gespeichert.').first()).toBeVisible()

  await page.context().addCookies([{ name: 'locale', value: 'en', url: new URL(page.url()).origin }])
  await page.setViewportSize({ width: 390, height: 844 })
  await page.reload()
  await expect(toggle).toBeVisible()
  await toggle.scrollIntoViewIfNeeded()
  await page.screenshot({ path: join(SHOTS, 'en-schmal-390.png') })
})

test('with the page number the bottom margin is at least 14 mm, a smaller one from before is named', async ({ browser }) => {
  mkdirSync(SHOTS, { recursive: true })
  const { page } = await openAdmin(browser)
  // High enough for the whole form, else the bar at the top lies over it in the pictures.
  await page.setViewportSize({ width: 1280, height: 2200 })
  await page.goto('/billing/settings')
  const card = page.locator('wa-card').filter({ has: page.locator('wa-switch[name="printPageNumber"]') })
  const toggle = card.locator('wa-switch[name="printPageNumber"]')
  const bottom = card.locator('wa-input[name="bottom"]')
  const error = bottom.locator('[data-form-error]')
  const save = async () => {
    const answer = page.waitForResponse(response => (response.request().postData() ?? '').includes('UpdatePdfFrame'))
    await card.locator('form').getByRole('button', { name: 'Speichern' }).click()

    return (await (await answer).json()) as { errors?: unknown[] }
  }

  // Too small with the page number: the API refuses, the message stands at the field.
  await expect(bottom.getByText('Mindestens 14 mm')).toBeVisible()
  await bottom.locator('input').fill('5')
  await expect(error).toHaveCount(0)
  expect((await save()).errors).toHaveLength(1)
  await expect(error).toContainText('mindestens 14 mm')
  await bottom.scrollIntoViewIfNeeded()
  await card.locator('form').screenshot({ path: join(SHOTS, 'de-rand-zu-klein.png') })

  // Without it the margin is free, the hint is gone.
  await toggle.click({ position: { x: 20, y: 12 } })
  expect((await save()).errors).toBeUndefined()
  await page.reload()
  await expect(bottom.locator('input')).toHaveValue('5')
  await expect(bottom.getByText('Mindestens 14 mm')).toHaveCount(0)

  // The saved margin and the page number turned on: named at once, not changed.
  await toggle.click({ position: { x: 20, y: 12 } })
  await expect(error).toContainText('Gib mindestens 14 mm ein')
  await expect(bottom.locator('input')).toHaveValue('5')
  await card.locator('form').screenshot({ path: join(SHOTS, 'de-rand-von-frueher.png') })

  // As before for the next test.
  await bottom.locator('input').fill('25')
  await expect(error).toHaveCount(0)
  expect((await save()).errors).toBeUndefined()
})
