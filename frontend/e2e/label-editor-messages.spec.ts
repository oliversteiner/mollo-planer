import { mkdirSync } from 'node:fs'
import { join } from 'node:path'
import { expect, test } from '@playwright/test'
import type { Locator, Page } from '@playwright/test'
import { artisan, enterCode, freshTotp, login, PASSWORD, resetThrottles, TOTP_SECRET } from './support/helpers'

/**
 * Auftrag 148: the messages of the label editor are never cut off, also with many of them in a small window; and the
 * assistant lists the projects in the order of the sidebar (121 B). Test data only. Screenshots (R1) go to
 * next-work/abnahme/148 of the main working copy, never into Git.
 */
const SCREENSHOT_DIR = process.env.SCREENSHOTS_DIR ?? join(process.cwd(), '..', 'next-work', 'abnahme', '148')

const SIZES = [{ width: 1280, height: 720 }, { width: 800, height: 500 }, { width: 390, height: 720 }]

async function signIn(page: Page): Promise<void> {
  resetThrottles()
  await login(page, 'admin@e2e.test', PASSWORD)
  await expect(page.getByRole('heading', { name: 'Zweiter Faktor' })).toBeVisible()
  await enterCode(page, await freshTotp(TOTP_SECRET))
  await expect(page).toHaveURL(/\/$/)
}

/** Projects the admin owns, stored out of order; returns the id of the first. */
function projects(...names: string[]): string {
  const out = artisan('tinker', `--execute=${[
    `$admin = App\\Models\\User::where("email", "admin@e2e.test")->first();`,
    ...names.map(name => `$p = App\\Models\\Project::factory()->withMember($admin, App\\Enums\\ProjectRole::OWNER)->create(["name" => "${name}"]); echo "ID:".$p->id." ";`)
  ].join(' ')}`)

  return out.match(/ID:(\d+)/)![1]!
}

async function box(locator: Locator) {
  return (await locator.boundingBox())!
}

for (const size of SIZES) {
  test(`label editor at ${size.width}×${size.height}: five messages, all visible above the buttons`, async ({ page }) => {
    const id = projects(`Meldungen ${size.width}`)
    artisan('tinker', `--execute=App\\Models\\Project::find(${id})->labels()->create(["key" => "organization", "names" => ["de" => "Organisation"], "color" => "blue", "position" => 0]);`)

    await page.setViewportSize(size)
    await signIn(page)
    await page.goto(`/projects/${id}/settings`)
    await page.getByRole('button', { name: 'Labels bearbeiten' }).first().click()

    const dialog = page.locator('wa-dialog[open]')
    const keys = dialog.locator('wa-input.label-row-key input')

    for (const [index, key] of ['spons!', '????', 'organization', '', '!!!'].entries()) {
      await dialog.getByRole('button', { name: 'Label hinzufügen' }).click()
      await keys.nth(index).fill(key)
    }
    await dialog.getByRole('button', { name: 'Speichern' }).click()

    const list = dialog.locator('.label-problems')

    await expect(page.locator('wa-dialog[open]')).toHaveCount(1)
    await expect(list.locator('li')).toHaveCount(5)
    await expect(page.getByRole('alert').filter({ hasText: 'Label 2' })).toHaveCount(1)
    await expect(keys.first()).toBeFocused()

    mkdirSync(SCREENSHOT_DIR, { recursive: true })
    await page.screenshot({ path: join(SCREENSHOT_DIR, `de-label-editor-meldungen-${size.width}x${size.height}.png`) })

    for (const item of await list.locator('li').all()) {
      await expect(item).toBeInViewport({ ratio: 1 })
    }
    const last = await box(list.locator('li').last())
    const area = await box(list)
    const save = await box(dialog.getByRole('button', { name: 'Speichern' }))
    const field = await box(keys.first())

    // Not cut by the list's own edge, above the buttons, and not over the field with the focus.
    expect(last.y + last.height).toBeLessThanOrEqual(area.y + area.height + 1)
    expect(area.y + area.height).toBeLessThanOrEqual(save.y + 1)
    expect(field.y).toBeGreaterThanOrEqual(0)
    expect(field.y + field.height).toBeLessThanOrEqual(area.y + 1)
  })
}

test('template dialog: the messages stand above the buttons too', async ({ page }) => {
  await signIn(page)
  await page.goto('/templates')
  await page.getByRole('button', { name: 'Vorlage anlegen' }).first().click()

  const dialog = page.locator('wa-dialog.template-dialog[open]')

  await dialog.getByRole('textbox', { name: 'Name' }).first().fill('Meldungen')
  await dialog.getByRole('button', { name: 'Label hinzufügen' }).click()
  await dialog.locator('wa-input.label-row-key input').fill('spons!')
  await dialog.getByRole('button', { name: 'Speichern' }).click()
  await expect(dialog.locator('[slot="footer"] .label-problems li')).toHaveCount(1)
})

test('assistant: the projects in the order of the sidebar', async ({ page }) => {
  projects('Zebra', 'Ärzte', 'club', 'Banderole neu')
  await signIn(page)
  await page.goto('/assistant')

  const sidebar = page.locator('.sidebar-project-list a')
  await expect(sidebar.filter({ hasText: 'Zebra' })).toBeVisible()

  // A select, or a combobox with search when the list is long.
  const options = page.getByTestId('assistant-project').locator('wa-option')
  await expect(options.filter({ hasText: 'Zebra' })).toHaveCount(1)

  const names = (await sidebar.allTextContents()).map(name => name.trim())
  // The first option is "Automatisch".
  const offered = (await options.allTextContents()).map(name => name.trim()).slice(1)

  expect(offered).toEqual(names.filter(name => offered.includes(name)))
  expect(offered.indexOf('Ärzte')).toBeLessThan(offered.indexOf('Banderole neu'))
  expect(offered.indexOf('club')).toBeLessThan(offered.indexOf('Zebra'))
})
