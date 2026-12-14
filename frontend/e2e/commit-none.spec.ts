import { mkdirSync } from 'node:fs'
import { join } from 'node:path'
import { expect, test } from '@playwright/test'
import type { Page } from '@playwright/test'
import { artisan, enterCode, freshTotp, login, PASSWORD, resetThrottles, TOTP_SECRET } from './support/helpers'

/**
 * Commit of a task (Auftrag 87, list since Auftrag 48): «None» is accepted and stored as none, the button «Ohne Commit»
 * sets it, and the field is not capitalised or corrected. Screenshots for the review (R1) go to next-work/abnahme/87, never into Git.
 */
const SCREENSHOT_DIR = process.env.SCREENSHOTS_DIR ?? join(process.cwd(), '..', 'next-work', 'abnahme', '87')

async function screenshot(page: Page, name: string): Promise<void> {
  mkdirSync(SCREENSHOT_DIR, { recursive: true })
  await page.screenshot({ path: join(SCREENSHOT_DIR, `${name}.png`) })
}

test('commit: «None» is taken, the button sets «none», the field is not auto-corrected', async ({ page }) => {
  test.setTimeout(120_000)
  const stamp = Date.now().toString(36)

  artisan('tinker', `--execute=${[
    `$todo = App\\Models\\Todo::whereHas("milestone", fn ($q) => $q->where("project_id", 1))->first();`,
    `App\\Models\\Task::factory()->for($todo)->create(["status" => App\\Enums\\TaskStatus::DONE, "title" => "Erledigt A ${stamp}"]);`,
    `App\\Models\\Task::factory()->for($todo)->create(["status" => App\\Enums\\TaskStatus::DONE, "title" => "Erledigt B ${stamp}"]);`,
    `App\\Models\\Task::factory()->for($todo)->create(["status" => App\\Enums\\TaskStatus::OPEN, "title" => "Offen ${stamp}"]);`
  ].join(' ')}`)

  resetThrottles()
  await login(page, 'admin@e2e.test', PASSWORD)
  await expect(page.getByRole('heading', { name: 'Zweiter Faktor' })).toBeVisible()
  await enterCode(page, await freshTotp(TOTP_SECRET))
  await expect(page).toHaveURL(/\/$/)

  await page.goto('/projects/1/kanban')
  const commit = () => page.locator('wa-input[name="commit"]:visible')

  // A: typed «None» (capital), accepted when the field is left.
  await page.getByText(`Erledigt A ${stamp}`).first().click()
  await expect(commit()).toBeVisible()
  const inner = commit().locator('input')

  await expect(inner).toHaveAttribute('autocapitalize', 'off')
  await expect(inner).toHaveAttribute('spellcheck', 'false')
  await inner.fill('None')
  await inner.blur()
  const noneItem = () => page.locator('.commit-item:visible', { hasText: 'Ohne Commit' })
  await expect(noneItem()).toBeVisible()
  await expect(page.locator('[data-commit-none]:visible')).toHaveCount(0)
  await screenshot(page, 'de-none-eingegeben')
  await page.keyboard.press('Escape')

  // B: the button.
  await page.getByText(`Erledigt B ${stamp}`).first().click()
  await expect(page.locator('[data-commit-none]:visible')).toBeVisible()
  await screenshot(page, 'de-taste-ohne-commit')
  await page.locator('[data-commit-none]:visible').click()
  await expect(noneItem()).toBeVisible()
  await expect(page.locator('[data-commit-none]:visible')).toHaveCount(0)
  await page.keyboard.press('Escape')

  // Not done: no button.
  await page.getByText(`Offen ${stamp}`).first().click()
  await expect(commit()).toBeVisible()
  await expect(page.locator('[data-commit-none]:visible')).toHaveCount(0)
})
