import { mkdirSync } from 'node:fs'
import { join } from 'node:path'
import { expect, test } from '@playwright/test'
import type { Page } from '@playwright/test'
import { artisan, enterCode, freshTotp, login, PASSWORD, resetThrottles, TOTP_SECRET } from './support/helpers'

/**
 * The AI context card (Auftrag 121 E): the file shows its upload time and size and its content can be looked at; the
 * error at the field goes when the file is removed, replaced or chosen again; "Speichern" only shows when there is
 * something to save; removing the file is undone from the message. Pictures go to next-work/abnahme/121 (rule R1).
 */
const SCREENSHOT_DIR = process.env.SCREENSHOTS_DIR ?? join(process.cwd(), '..', 'next-work', 'abnahme', '121')

async function screenshot(page: Page, name: string): Promise<void> {
  mkdirSync(SCREENSHOT_DIR, { recursive: true })
  await page.screenshot({ path: join(SCREENSHOT_DIR, `${name}.png`) })
}

test('file info, content, error that goes, save only when needed, undo of removing', async ({ page }) => {
  const name = `Kontext ${Date.now().toString(36)}`
  const id = artisan('tinker', `--execute=${[
    `$admin = App\\Models\\User::where("email", "admin@e2e.test")->first();`,
    `$project = App\\Models\\Project::factory()->withMember($admin, App\\Enums\\ProjectRole::OWNER)->create(["name" => "${name}"]);`,
    `echo $project->id;`
  ].join(' ')}`).trim().split(/\s+/).at(-1)!

  resetThrottles()
  await login(page, 'admin@e2e.test', PASSWORD)
  await enterCode(page, await freshTotp(TOTP_SECRET))
  await expect(page).toHaveURL(/\/$/)
  await page.goto(`/projects/${id}/settings`)

  const card = page.locator('wa-card', { hasText: 'KI-Kontext' })
  const save = card.getByRole('button', { name: 'Speichern' })
  const chooser = card.locator('input[type=file]')

  await expect(card).toBeVisible()
  await expect(save).toHaveCount(0)

  // Too big: the error shows and goes with the next choice.
  await chooser.setInputFiles({ name: 'gross.md', mimeType: 'text/markdown', buffer: Buffer.alloc(110 * 1024, 'a') })
  await expect(card.getByText('Die Datei ist grösser als 100 KB.')).toBeVisible()

  await chooser.setInputFiles({ name: 'kontext.md', mimeType: 'text/markdown', buffer: Buffer.from('Ziele und Begriffe des Projekts.') })
  await expect(card.getByText('Die Datei ist grösser als 100 KB.')).toHaveCount(0)
  await expect(card.getByText('kontext.md')).toBeVisible()
  await expect(card.getByText(/hochgeladen .* · 32 Zeichen/)).toBeVisible()
  await expect(save).toHaveCount(0)

  await card.locator('wa-details').locator('summary').click()
  await expect(card.locator('.ai-file-text')).toHaveText('Ziele und Begriffe des Projekts.')
  await screenshot(page, 'de-ki-kontext-datei')

  // Text typed: now there is something to save.
  await card.locator('wa-textarea textarea').fill('Etwas Text')
  await expect(save).toBeVisible()
  await screenshot(page, 'de-ki-kontext-speichern')
  await save.click()
  await expect(save).toHaveCount(0)
  // After saving the focus is in the text field (the button that had it is gone).
  await expect(card.locator('wa-textarea textarea')).toBeFocused()

  // Removing the file is undone from the message.
  await card.getByRole('button', { name: 'Datei entfernen' }).click()
  await expect(card.getByText('kontext.md')).toHaveCount(0)
  await page.locator('wa-toast').getByRole('button', { name: 'Rückgängig' }).click()
  await expect(card.getByText('kontext.md')).toBeVisible()

  // Typed text stays when the file changes (removing, undoing, replacing), and "Speichern" stays.
  const field = card.locator('wa-textarea textarea')
  await field.fill('Noch nicht gespeicherter Text')
  await card.getByRole('button', { name: 'Datei entfernen' }).click()
  await expect(card.getByText('kontext.md')).toHaveCount(0)
  await expect(field).toHaveValue('Noch nicht gespeicherter Text')
  await expect(save).toBeVisible()
  await page.locator('wa-toast').getByRole('button', { name: 'Rückgängig' }).click()
  await expect(card.getByText('kontext.md')).toBeVisible()
  await expect(field).toHaveValue('Noch nicht gespeicherter Text')
  await chooser.setInputFiles({ name: 'neu.md', mimeType: 'text/markdown', buffer: Buffer.from('Neu.') })
  await expect(card.getByText('neu.md')).toBeVisible()
  await expect(field).toHaveValue('Noch nicht gespeicherter Text')
})
