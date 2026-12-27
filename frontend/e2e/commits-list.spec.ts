import { mkdirSync } from 'node:fs'
import { join } from 'node:path'
import { expect, test } from '@playwright/test'
import type { Page } from '@playwright/test'
import { FRONTEND_URL } from './support/environment'
import { artisan, enterCode, freshTotp, login, PASSWORD, resetThrottles, TOTP_SECRET } from './support/helpers'

/**
 * Several commits per task (Auftrag 48): the task details list every commit as a short hash; one is added in the
 * field and removed with its button. Screenshots for the review (R1) go to next-work/abnahme/48, never into Git.
 */
const SCREENSHOT_DIR = process.env.SCREENSHOTS_DIR ?? join(process.cwd(), '..', 'next-work', 'abnahme', '48')

async function screenshot(page: Page, name: string): Promise<void> {
  mkdirSync(SCREENSHOT_DIR, { recursive: true })
  await page.screenshot({ path: join(SCREENSHOT_DIR, `${name}.png`) })
}

test('commits: two are listed, one more is added, one is removed', async ({ page, context }) => {
  test.setTimeout(120_000)
  const stamp = Date.now().toString(36)

  artisan('tinker', `--execute=${[
    `$todo = App\\Models\\Todo::whereHas("milestone", fn ($q) => $q->where("project_id", 1))->first();`,
    `$task = App\\Models\\Task::factory()->for($todo)->create(["status" => App\\Enums\\TaskStatus::DONE, "title" => "Zwei Commits ${stamp}"]);`,
    `$task->setCommitList(["83258dd4f1e2a7b9c0d1e2f3a4b5c6d7e8f9a0b1", "9c45cb9"]); $task->save();`
  ].join(' ')}`)

  resetThrottles()
  await login(page, 'admin@e2e.test', PASSWORD)
  await enterCode(page, await freshTotp(TOTP_SECRET))
  await expect(page).toHaveURL(/\/$/)

  await page.goto('/projects/1/kanban')
  await page.getByText(`Zwei Commits ${stamp}`).first().click()
  const items = page.locator('.commit-item:visible code')
  await expect(items).toHaveText(['83258dd', '9c45cb9'])
  await expect(items.first()).toHaveAttribute('title', '83258dd4f1e2a7b9c0d1e2f3a4b5c6d7e8f9a0b1')
  await screenshot(page, 'de-zwei-commits')

  const input = page.locator('wa-input[name="commit"]:visible input')
  await input.fill('ABC1234')
  await input.blur()
  await expect(items).toHaveText(['83258dd', '9c45cb9', 'abc1234'])
  await expect(input).toHaveValue('')
  // Two own changes in quick succession can show «changed elsewhere» (useProjectMutation, reported in Auftrag 48).
  await page.waitForTimeout(1000)
  await screenshot(page, 'de-commit-hinzugefuegt')

  await page.locator('wa-button:has(wa-icon[aria-label="Commit 9c45cb9 entfernen"]):visible').click()
  await expect(items).toHaveText(['83258dd', 'abc1234'])
  await page.waitForTimeout(1000)

  // An invalid hash is refused with the message at the field, the list stays.
  await input.fill('xyz')
  await input.blur()
  await expect(page.getByText('Gib einen Hash mit 7 bis 40 Zeichen ein').first()).toBeVisible()
  await expect(items).toHaveText(['83258dd', 'abc1234'])
  await expect(input).toHaveValue('xyz')
  await screenshot(page, 'de-ungueltig')

  await page.setViewportSize({ width: 390, height: 844 })
  await screenshot(page, 'de-schmal-390')

  await page.setViewportSize({ width: 1280, height: 800 })
  await context.addCookies([{ name: 'locale', value: 'en', url: FRONTEND_URL }])
  // The open task is in the address, so the details open again after the reload.
  await page.reload()
  await expect(page.locator('wa-button:has(wa-icon[aria-label="Remove commit 83258dd"]):visible')).toBeVisible()
  await screenshot(page, 'en-commits')
})
