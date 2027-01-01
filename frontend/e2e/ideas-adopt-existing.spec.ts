import { mkdirSync } from 'node:fs'
import { join } from 'node:path'
import { expect, test } from '@playwright/test'
import type { Page } from '@playwright/test'
import { artisan, enterCode, expectAtMostOneDialog, freshTotp, login, PASSWORD, resetThrottles, TOTP_SECRET } from './support/helpers'

/**
 * A proposal for a new project goes into an existing project when the person it is addressed to chooses so (Auftrag
 * 121 I-1). Screenshots for the review (rule R1) go to next-work/abnahme/121 of the main working copy, never into Git.
 */
const SCREENSHOT_DIR = process.env.SCREENSHOTS_DIR ?? join(process.cwd(), '..', 'next-work', 'abnahme', '121')

async function screenshot(page: Page, name: string): Promise<void> {
  mkdirSync(SCREENSHOT_DIR, { recursive: true })
  await page.screenshot({ path: join(SCREENSHOT_DIR, `${name}.png`) })
}

test('a proposal for a new project goes into an existing project chosen in the dialog', async ({ page }) => {
  const suffix = Date.now().toString(36)
  const title = `Marketing-Plan ${suffix}`
  const project = `Mollo Marketing ${suffix}`

  artisan('tinker', `--execute=${[
    `$admin = App\\Models\\User::where("email", "admin@e2e.test")->first();`,
    `App\\Models\\Project::factory()->withMember($admin, App\\Enums\\ProjectRole::OWNER)->create(["name" => "${project}"]);`,
    `$agent = App\\Models\\User::factory()->agent()->create(["name" => "Ada"]);`,
    `$draft = json_encode(["format" => "planer-v2", "revision" => 0, "excerpt" => true, "project" => ["name" => "${title}", "locale" => "de", "members" => []], "milestones" => [["id" => "m-new-1", "title" => "Kampagne", "todos" => [["id" => "t-new-1", "title" => "Texte", "tasks" => [["id" => "k-new-1", "title" => "Newsletter schreiben", "status" => "open"]]]]]]]);`,
    `App\\Models\\Idea::factory()->create(["user_id" => $agent->id, "addressed_to_user_id" => $admin->id, "kind" => App\\Enums\\IdeaKind::PROJECT, "title" => "${title}", "draft" => $draft]);`
  ].join(' ')}`)

  resetThrottles()
  await login(page, 'admin@e2e.test', PASSWORD)
  await expect(page.getByRole('heading', { name: 'Zweiter Faktor' })).toBeVisible()
  await enterCode(page, await freshTotp(TOTP_SECRET))
  await expect(page).toHaveURL(/\/$/)

  await page.goto('/ideas?filter=for-me')
  const card = page.locator('wa-card', { hasText: title })

  await card.getByRole('button', { name: 'Als Projekt anlegen' }).click()
  const dialog = page.locator('wa-dialog[open]')
  const target = dialog.locator('[data-testid="adopt-target"]')

  await expect(target).toBeVisible()
  await expect(dialog.getByRole('button', { name: 'Projekt anlegen' })).toBeEnabled()
  await screenshot(page, 'de-annehmen-neues-projekt')

  await target.click()
  await target.getByRole('option', { name: project }).click()
  await expect(dialog.getByText(`Der Vorschlag ergänzt das Projekt ${project}.`)).toBeVisible()
  await expect(dialog.getByRole('button', { name: 'Übernehmen' })).toBeEnabled()
  await expectAtMostOneDialog(page)
  await screenshot(page, 'de-annehmen-bestehendes-projekt')

  await dialog.getByRole('button', { name: 'Übernehmen' }).click()
  await expect(page.locator('wa-dialog[open]')).toHaveCount(0)
  await expect(page.getByText(`Vorschlag in ${project} übernommen.`, { exact: true })).toBeVisible()
  // Adopted ideas go to the archive (Auftrag 110).
  await expect(card).toHaveCount(0)
  await page.goto('/ideas?filter=archive')
  await expect(card).toContainText('Angenommen')
  await expect(card.getByRole('link', { name: project })).toBeVisible()
  await screenshot(page, 'de-angenommen-bestehendes-projekt')
})
