import { mkdirSync } from 'node:fs'
import { join } from 'node:path'
import { expect, test } from '@playwright/test'
import type { Page } from '@playwright/test'
import { artisan, enterCode, freshTotp, login, PASSWORD, resetThrottles, TOTP_SECRET } from './support/helpers'

/**
 * Auftrag 127 B in the real interface (rule R1): a reference in the palette (Cmd/Ctrl+K) finds the thing, Enter jumps,
 * a pasted commit line finds several, an unknown reference says so, «M2» works with and without a project. Pictures
 * (light and dark, narrow phone) go to next-work/abnahme/127 (the folder is not in Git).
 */
const SCREENSHOT_DIR = process.env.SCREENSHOTS_DIR ?? join(process.cwd(), '..', 'next-work', 'abnahme', '127')

async function screenshot(page: Page, name: string): Promise<void> {
  mkdirSync(SCREENSHOT_DIR, { recursive: true })
  await page.addStyleTag({ content: '#nuxt-devtools-anchor { display: none !important; }' })
  await page.waitForTimeout(300)
  await page.screenshot({ path: join(SCREENSHOT_DIR, `${name}.png`) })
}

/** Cmd/Ctrl+K; the page may not have hydrated yet, so the key is tried again until the palette is there. */
async function openPalette(page: Page): Promise<void> {
  await page.waitForLoadState('networkidle')
  await expect(async () => {
    if (!(await page.locator('#command-search').isVisible())) {
      await page.keyboard.press('Control+k')
    }
    await expect(page.locator('#command-search')).toBeVisible({ timeout: 1000 })
  }).toPass({ timeout: 15_000 })
}

async function closePalette(page: Page): Promise<void> {
  await page.keyboard.press('Escape')
  await expect(page.locator('#command-search')).toBeHidden()
}

test('a reference in the palette finds the thing and Enter jumps there', async ({ page }) => {
  test.setTimeout(120_000)
  const name = `Kennung ${Date.now().toString(36)}`
  const [projectId, taskId, todoId, secondMilestoneId, secondTaskId] = artisan('tinker', `--execute=${[
    `$admin = App\\Models\\User::where("email", "admin@e2e.test")->first();`,
    `$project = App\\Models\\Project::factory()->withMember($admin, App\\Enums\\ProjectRole::OWNER)->create(["name" => "${name}"]);`,
    `$first = App\\Models\\Milestone::factory()->create(["project_id" => $project->id, "position" => 1, "title" => "Erster Meilenstein"]);`,
    `$second = App\\Models\\Milestone::factory()->create(["project_id" => $project->id, "position" => 2, "title" => "Zweiter Meilenstein"]);`,
    `$todo = App\\Models\\Todo::factory()->create(["milestone_id" => $first->id, "title" => "Kennungs-ToDo"]);`,
    `$task = App\\Models\\Task::factory()->create(["todo_id" => $todo->id, "title" => "Kennungs-Task"]);`,
    `$other = App\\Models\\Task::factory()->create(["todo_id" => $todo->id, "title" => "Zweiter Task"]);`,
    `echo implode(" ", [$project->id, $task->id, $todo->id, $second->id, $other->id]);`
  ].join(' ')}`).trim().split(/\s+/).slice(-5)

  resetThrottles()
  await login(page, 'admin@e2e.test', PASSWORD)
  await enterCode(page, await freshTotp(TOTP_SECRET))
  await expect(page).toHaveURL(/\/$/)

  // Three spellings of one reference: the task is found, and it is the active entry.
  for (const typed of [`k-${taskId}`, `K${taskId}`, `k ${taskId}`]) {
    await openPalette(page)
    await page.locator('#command-search input').fill(typed)
    const hit = page.getByRole('option', { name: /Kennungs-Task/ })
    await expect(hit).toBeVisible()
    await expect(hit).toHaveAttribute('aria-selected', 'true')
    await expect(hit).toContainText(`k-${taskId}`)
    await closePalette(page)
  }

  // A commit line with two references: both hits, in the order of the text, and Enter jumps to the first.
  await openPalette(page)
  await page.locator('#command-search input').fill(`Fix title (t-${todoId}, k-${taskId})`)
  await expect(page.getByRole('option')).toHaveCount(2)
  await expect(page.getByRole('option').first()).toContainText('Kennungs-ToDo')
  await screenshot(page, 'de-hell-zwei-treffer')
  await closePalette(page)

  // Enter jumps: the task opens on its page.
  await openPalette(page)
  await page.locator('#command-search input').fill(`k-${taskId}`)
  await expect(page.getByRole('option', { name: /Kennungs-Task/ })).toBeVisible()
  await page.locator('#command-search input').press('Enter')
  await expect(page).toHaveURL(new RegExp(`/projects/${projectId}\\?task=${taskId}`))
  await expect(page.locator('wa-drawer.task-drawer[open]')).toContainText('Kennungs-Task')

  // Unknown reference: the message says so, no «Nichts gefunden».
  await page.goto('/')
  await openPalette(page)
  await page.locator('#command-search input').fill('k-99999999')
  await expect(page.getByText('k-99999999 nicht gefunden oder kein Zugriff.')).toBeVisible()
  await expect(page.getByText('Nichts gefunden.')).toHaveCount(0)
  await screenshot(page, 'de-hell-nicht-gefunden')
  await closePalette(page)

  // «M2» without a project: the second milestone of every project the person sees (Auftrag 140 C), here too.
  await openPalette(page)
  await page.locator('#command-search input').fill('M2')
  await expect(page.getByRole('option', { name: /Zweiter Meilenstein/ })).toBeVisible()
  await expect(page.getByRole('option', { name: /Zweiter Meilenstein/ })).toContainText(`m-${secondMilestoneId}`)
  await screenshot(page, 'de-hell-m2-ohne-projekt')
  await closePalette(page)
  await page.goto(`/projects/${projectId}/kanban`)
  await openPalette(page)
  await page.locator('#command-search input').fill('M2')
  await expect(page.getByRole('option', { name: /Zweiter Meilenstein/ })).toBeVisible()
  await expect(page.getByRole('option', { name: /Zweiter Meilenstein/ })).toContainText(`m-${secondMilestoneId}`)
  await closePalette(page)

  // Dark and narrow, for the pictures.
  await page.setViewportSize({ width: 390, height: 844 })
  await page.emulateMedia({ colorScheme: 'dark' })
  await openPalette(page)
  await page.locator('#command-search input').fill(`t-${todoId} k-${secondTaskId}`)
  await expect(page.getByRole('option')).toHaveCount(2)
  // A task and a todo with the same id stay two hits (the cache keeps them apart).
  await expect(page.getByRole('option').nth(0)).toContainText(`t-${todoId}`)
  await expect(page.getByRole('option').nth(1)).toContainText(`k-${secondTaskId}`)
  await expect(page.getByRole('option').nth(1)).toContainText('Zweiter Task')
  await screenshot(page, 'de-dunkel-390-treffer')
})
