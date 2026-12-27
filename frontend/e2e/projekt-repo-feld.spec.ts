import { mkdirSync } from 'node:fs'
import { join } from 'node:path'
import { expect, test } from '@playwright/test'
import type { Page } from '@playwright/test'
import { FRONTEND_URL } from './support/environment'
import { artisan, enterCode, freshTotp, login, PASSWORD, resetThrottles, TOTP_SECRET } from './support/helpers'

/**
 * Auftrag 120: the repository of a project (project settings) and the button «Auf GitHub öffnen» at the commits of a
 * task. Pictures for the review (R1) go to next-work/abnahme/120, never into Git.
 */
const SCREENSHOT_DIR = process.env.SCREENSHOTS_DIR ?? join(process.cwd(), '..', 'next-work', 'abnahme', '120')

async function screenshot(page: Page, name: string): Promise<void> {
  mkdirSync(SCREENSHOT_DIR, { recursive: true })
  await page.addStyleTag({ content: '#nuxt-devtools-anchor { display: none !important; }' })
  await page.waitForTimeout(400)
  await page.screenshot({ path: join(SCREENSHOT_DIR, `${name}.png`) })
}

test('repository: set in the settings, link button at the commits, wrong form refused, removed again', async ({ page, context }) => {
  test.setTimeout(180_000)
  const stamp = Date.now().toString(36)
  const taskTitle = `Mit Commit ${stamp}`

  const id = artisan('tinker', `--execute=${[
    `$admin = App\\Models\\User::where("email", "admin@e2e.test")->first();`,
    `$project = App\\Models\\Project::factory()->withMember($admin, App\\Enums\\ProjectRole::OWNER)->create(["name" => "Repo ${stamp}"]);`,
    `$milestone = App\\Models\\Milestone::factory()->for($project)->create(); $todo = App\\Models\\Todo::factory()->for($milestone)->create();`,
    `$task = App\\Models\\Task::factory()->for($todo)->create(["status" => App\\Enums\\TaskStatus::DONE, "title" => "${taskTitle}"]);`,
    `$task->setCommitList(["83258dd4f1e2a7b9c0d1e2f3a4b5c6d7e8f9a0b1", "9c45cb9"]); $task->save();`,
    `echo "PROJECT:" . $project->id;`
  ].join(' ')}`).split('PROJECT:')[1]!.trim()

  resetThrottles()
  await login(page, 'admin@e2e.test', PASSWORD)
  await enterCode(page, await freshTotp(TOTP_SECRET))
  await expect(page).toHaveURL(/\/$/)

  // Without a repository: commits, but no link button.
  await page.goto(`/projects/${id}/kanban`)
  await page.getByText(taskTitle).first().click()
  await expect(page.locator('.commit-item:visible')).toHaveCount(2)
  await expect(page.locator('wa-button:has(wa-icon[aria-label$="auf GitHub öffnen"]):visible')).toHaveCount(0)
  await screenshot(page, 'de-ohne-repository')

  // The settings: a wrong form is refused at the field.
  await page.goto(`/projects/${id}/settings`)
  const field = page.locator('wa-input[name="repository"] input')
  await expect(field).toHaveValue('')
  await field.scrollIntoViewIfNeeded()
  await screenshot(page, 'de-einstellungen-leer')
  await field.fill('https://github.com/owner/name')
  await page.getByRole('button', { name: 'Speichern', exact: true }).first().click()
  await expect(page.getByText('Das Repository muss die Form Besitzer/Name haben').first()).toBeVisible()
  await screenshot(page, 'de-einstellungen-falsch')

  // A right one is saved and stays after a reload.
  await field.fill('owner/name')
  await page.getByRole('button', { name: 'Speichern', exact: true }).first().click()
  await expect(page.locator('wa-toast-item', { hasText: 'Projekt gespeichert' })).toBeVisible()
  await page.reload()
  await expect(field).toHaveValue('owner/name')
  await field.scrollIntoViewIfNeeded()
  await screenshot(page, 'de-einstellungen-gesetzt')

  // Many page loads within a minute: the limit of requests is not what is tested here.
  resetThrottles()

  // At the commits: one link button per commit, to the commit on GitHub, in a new tab.
  await page.goto(`/projects/${id}/kanban`)
  await page.getByText(taskTitle).first().click()
  const link = page.locator('wa-button:has(wa-icon[aria-label="Commit 9c45cb9 auf GitHub öffnen"]):visible')
  await expect(link).toBeVisible()
  expect(await link.evaluate(element => (element as unknown as { href: string }).href)).toBe('https://github.com/owner/name/commit/9c45cb9')
  expect(await link.evaluate(element => (element as unknown as { target: string }).target)).toBe('_blank')
  await expect(page.locator('wa-button:has(wa-icon[aria-label$="auf GitHub öffnen"]):visible')).toHaveCount(2)
  await screenshot(page, 'de-mit-link-taste')

  await page.emulateMedia({ colorScheme: 'dark' })
  await screenshot(page, 'de-dunkel-mit-link-taste')
  await page.emulateMedia({ colorScheme: 'light' })

  await page.setViewportSize({ width: 390, height: 844 })
  await screenshot(page, 'de-schmal-390-mit-link-taste')

  await page.setViewportSize({ width: 1280, height: 800 })
  await context.addCookies([{ name: 'locale', value: 'en', url: FRONTEND_URL }])
  await page.reload()
  await expect(page.locator('wa-button:has(wa-icon[aria-label="Open commit 9c45cb9 on GitHub"]):visible')).toBeVisible()
  await screenshot(page, 'en-mit-link-taste')
  await page.goto(`/projects/${id}/settings`)
  await expect(page.getByText('GitHub repository').first()).toBeVisible()
  await field.scrollIntoViewIfNeeded()
  await screenshot(page, 'en-einstellungen')

  // Emptied: no button any more.
  await context.addCookies([{ name: 'locale', value: 'de', url: FRONTEND_URL }])
  await page.reload()
  await field.fill('')
  await page.getByRole('button', { name: 'Speichern', exact: true }).first().click()
  await expect(page.locator('wa-toast-item', { hasText: 'Projekt gespeichert' })).toBeVisible()
  await page.goto(`/projects/${id}/kanban`)
  await page.getByText(taskTitle).first().click()
  await expect(page.locator('.commit-item:visible')).toHaveCount(2)
  await expect(page.locator('wa-button:has(wa-icon[aria-label$="auf GitHub öffnen"]):visible')).toHaveCount(0)
})
