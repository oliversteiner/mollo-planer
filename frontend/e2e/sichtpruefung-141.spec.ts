import { mkdirSync } from 'node:fs'
import { join } from 'node:path'
import { expect, test } from '@playwright/test'
import type { Page } from '@playwright/test'
import { artisan, enterCode, freshTotp, login, PASSWORD, resetThrottles, TOTP_SECRET } from './support/helpers'

/**
 * Auftrag 141 in the real interface (rule R1): A) quick typing of a reference in the palette raises no error toast,
 * B) the label of the field «GitHub-Repository» stays above the placeholder. Pictures go to next-work/abnahme/141
 * (the folder is not in Git).
 */
const SCREENSHOT_DIR = process.env.SCREENSHOTS_DIR ?? join(process.cwd(), '..', 'next-work', 'abnahme', '141')

async function screenshot(page: Page, name: string): Promise<void> {
  mkdirSync(SCREENSHOT_DIR, { recursive: true })
  await page.addStyleTag({ content: '#nuxt-devtools-anchor { display: none !important; }' })
  await page.waitForTimeout(400)
  await page.screenshot({ path: join(SCREENSHOT_DIR, `${name}.png`) })
}

/** Where the label of the field sits against the input: true when it lies above the input box (not on it). */
async function labelIsAbove(page: Page, name: string): Promise<boolean> {
  return page.evaluate((fieldName) => {
    const host = document.querySelector(`wa-input[name="${fieldName}"]`)!
    const label = host.shadowRoot!.querySelector('[part~="form-control-label"]')!.getBoundingClientRect()
    const input = host.shadowRoot!.querySelector('input')!.getBoundingClientRect()

    return label.top + label.height / 2 < input.top + 2
  }, name)
}

test('quick typing in the palette raises no error toast, and the repository label stays above the placeholder', async ({ page }) => {
  test.setTimeout(180_000)
  const stamp = Date.now().toString(36)
  const [projectId, taskId] = artisan('tinker', `--execute=${[
    `$admin = App\\Models\\User::where("email", "admin@e2e.test")->first();`,
    `$project = App\\Models\\Project::factory()->withMember($admin, App\\Enums\\ProjectRole::OWNER)->create(["name" => "Probe ${stamp}"]);`,
    `$milestone = App\\Models\\Milestone::factory()->create(["project_id" => $project->id]);`,
    `$todo = App\\Models\\Todo::factory()->create(["milestone_id" => $milestone->id]);`,
    `$task = App\\Models\\Task::factory()->create(["todo_id" => $todo->id, "title" => "Schnell getippt"]);`,
    `echo implode(" ", [$project->id, $task->id]);`
  ].join(' ')}`).trim().split(/\s+/).slice(-2)

  resetThrottles()
  await login(page, 'admin@e2e.test', PASSWORD)
  await enterCode(page, await freshTotp(TOTP_SECRET))
  await expect(page).toHaveURL(/\/$/)

  // A: the characters come quickly, one after the other; every prefix of the reference is a reference itself.
  await page.waitForLoadState('networkidle')
  await expect(async () => {
    if (!(await page.locator('#command-search').isVisible())) {
      await page.keyboard.press('Control+k')
    }
    await expect(page.locator('#command-search')).toBeVisible({ timeout: 1000 })
  }).toPass({ timeout: 15_000 })
  await page.locator('#command-search input').pressSequentially(`k-${taskId}`, { delay: 15 })
  const hit = page.getByRole('option', { name: /Schnell getippt/ })
  await expect(hit).toBeVisible()
  await expect(page.locator('wa-toast-item')).toHaveCount(0)
  await page.waitForTimeout(600)
  await expect(page.locator('wa-toast-item')).toHaveCount(0)
  await screenshot(page, 'de-hell-palette-schnell')
  await page.locator('#command-search input').press('Enter')
  await expect(page).toHaveURL(new RegExp(`/projects/${projectId}\\?task=${taskId}`))

  // B: the settings, empty field, label above the placeholder; light and dark, wide and narrow.
  await page.goto(`/projects/${projectId}/settings`)
  const field = page.locator('wa-input[name="repository"] input')
  await expect(field).toHaveValue('')
  await field.scrollIntoViewIfNeeded()
  expect(await labelIsAbove(page, 'repository')).toBe(true)
  expect(await labelIsAbove(page, 'name')).toBe(true)
  await screenshot(page, 'de-hell-breit-leer')
  await field.fill('octocat/hello-world')
  expect(await labelIsAbove(page, 'repository')).toBe(true)
  await screenshot(page, 'de-hell-breit-gefuellt')
  await field.fill('')

  await page.setViewportSize({ width: 390, height: 844 })
  await field.scrollIntoViewIfNeeded()
  expect(await labelIsAbove(page, 'repository')).toBe(true)
  await screenshot(page, 'de-hell-390-leer')

  await page.setViewportSize({ width: 820, height: 1180 })
  await page.emulateMedia({ colorScheme: 'dark' })
  await field.scrollIntoViewIfNeeded()
  expect(await labelIsAbove(page, 'repository')).toBe(true)
  await screenshot(page, 'de-dunkel-ipad-leer')
  await field.fill('octocat/hello-world')
  await screenshot(page, 'de-dunkel-ipad-gefuellt')
})
