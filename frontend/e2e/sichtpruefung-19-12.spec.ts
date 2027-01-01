import { mkdirSync } from 'node:fs'
import { join } from 'node:path'
import { expect, test } from '@playwright/test'
import type { Page } from '@playwright/test'
import { artisan, enterCode, freshTotp, login, PASSWORD, resetThrottles, TOTP_SECRET } from './support/helpers'

/**
 * The corrections from the review of 19.12. (Auftrag 114 D, 129 B and E): the Kanban loads with a spinner; in the
 * label editor a saved key is text with a lock, every message stands under the list and only the key is needed.
 * Screenshots (rule R1) go to next-work/abnahme/129 of the main working copy, never into Git.
 */
const SCREENSHOT_DIR = process.env.SCREENSHOTS_DIR ?? join(process.cwd(), '..', 'next-work', 'abnahme', '129')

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

function project(): string {
  const out = artisan('tinker', `--execute=${[
    `$admin = App\\Models\\User::where("email", "admin@e2e.test")->first();`,
    `$project = App\\Models\\Project::factory()->withMember($admin, App\\Enums\\ProjectRole::OWNER)->create(["name" => "Label-Projekt"]);`,
    `$project->labels()->create(["key" => "organization", "names" => ["de" => "Organisation", "en" => "Organization"], "color" => "blue", "position" => 0]);`,
    `echo $project->id;`
  ].join(' ')}`).trim().split(/\s+/)

  return out.at(-1)!
}

test('label editor: a fixed key as text, all messages under the list, a label with only a key', async ({ page }) => {
  const id = project()

  await signIn(page)
  await page.goto(`/projects/${id}/settings`)
  await page.getByRole('button', { name: 'Labels bearbeiten' }).first().click()

  const dialog = page.locator('wa-dialog[open]')

  await expect(dialog.locator('.label-row-key-fixed')).toHaveText('organization')

  const add = dialog.getByRole('button', { name: 'Label hinzufügen' })
  const keys = dialog.locator('wa-input.label-row-key input')

  for (const [index, key] of ['spons!', '????', 'organization'].entries()) {
    await add.click()
    await keys.nth(index).fill(key)
  }
  await add.click()
  await dialog.getByRole('button', { name: 'Speichern' }).click()

  await expect(dialog.locator('.label-problems li')).toHaveCount(4)
  await expect(dialog.locator('wa-input.label-row-key[data-invalid]')).toHaveCount(4)
  await expect(keys.first()).toBeFocused()
  await screenshot(page, 'de-label-editor-meldungen')

  await page.setViewportSize({ width: 390, height: 844 })
  await screenshot(page, 'de-label-editor-meldungen-390')
  await page.setViewportSize({ width: 1280, height: 720 })

  await keys.nth(0).fill('solo')
  for (const index of [3, 2, 1]) {
    await dialog.locator('.label-row').nth(index + 1).locator('wa-button:has(wa-icon[aria-label$="entfernen"])').click()
  }
  await expect(dialog.locator('.label-problems')).toHaveCount(0)
  await dialog.getByRole('button', { name: 'Speichern' }).click()
  await expect(page.locator('wa-dialog[open]')).toHaveCount(0)
  await expect(page.getByText('solo').first()).toBeVisible()
  await screenshot(page, 'de-label-nur-schluessel')
})

test('kanban: a spinner while the board loads', async ({ page }) => {
  const id = project()

  await signIn(page)
  await page.route('**/api', async (route) => {
    const body = route.request().postDataJSON() as { operationName?: string } | null

    if (body?.operationName === 'KanbanBoard') {
      await new Promise(resolve => setTimeout(resolve, 3000))
    }
    await route.fallback()
  })
  await page.goto(`/projects/${id}/kanban`)

  await expect(page.locator('.loading-state wa-spinner')).toBeVisible()
  await expect(page.locator('wa-skeleton')).toHaveCount(0)
  await screenshot(page, 'de-kanban-spinner')
})
