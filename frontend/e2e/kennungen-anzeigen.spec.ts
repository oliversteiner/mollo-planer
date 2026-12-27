import { mkdirSync } from 'node:fs'
import { join } from 'node:path'
import { expect, test } from '@playwright/test'
import type { Page } from '@playwright/test'
import { artisan, enterCode, freshTotp, login, PASSWORD, resetThrottles, TOTP_SECRET } from './support/helpers'

/**
 * Auftrag 127 C in the real interface (rule R1): the references of tasks, todos and milestones are visible as a pill at
 * the places of Laura's design (Auftrag 99, variant B), a double-click marks the whole reference and opens nothing,
 * and they are not shown on «Meine Tasks». Pictures (light and dark, narrow phone) go to next-work/abnahme/127.
 */
const SCREENSHOT_DIR = process.env.SCREENSHOTS_DIR ?? join(process.cwd(), '..', 'next-work', 'abnahme', '127')

async function screenshot(page: Page, name: string): Promise<void> {
  mkdirSync(SCREENSHOT_DIR, { recursive: true })
  await page.addStyleTag({ content: '#nuxt-devtools-anchor { display: none !important; }' })
  await page.waitForTimeout(400)
  await page.screenshot({ path: join(SCREENSHOT_DIR, `${name}.png`) })
}

const selection = (page: Page) => page.evaluate(() => window.getSelection()?.toString() ?? '')

test('references show as a pill, mark as a whole and open nothing', async ({ page }) => {
  test.setTimeout(180_000)
  const name = `Anzeige ${Date.now().toString(36)}`
  const [projectId, milestoneId, todoId, taskId] = artisan('tinker', `--execute=${[
    `$admin = App\\Models\\User::where("email", "admin@e2e.test")->first();`,
    `$project = App\\Models\\Project::factory()->withMember($admin, App\\Enums\\ProjectRole::OWNER)->create(["name" => "${name}"]);`,
    `$milestone = App\\Models\\Milestone::factory()->create(["project_id" => $project->id, "title" => "Kennungs-Meilenstein"]);`,
    `$todo = App\\Models\\Todo::factory()->create(["milestone_id" => $milestone->id, "title" => "Kennungs-ToDo"]);`,
    `$task = App\\Models\\Task::factory()->create(["todo_id" => $todo->id, "title" => "Kennungs-Task", "status" => "open"]);`,
    `echo implode(" ", [$project->id, $milestone->id, $todo->id, $task->id]);`
  ].join(' ')}`).trim().split(/\s+/).slice(-4)

  resetThrottles()
  await login(page, 'admin@e2e.test', PASSWORD)
  await enterCode(page, await freshTotp(TOTP_SECRET))
  await expect(page).toHaveURL(/\/$/)

  // Timeline: milestone, todo and task each show theirs; the todo and the milestone sit outside their toggle button.
  await page.goto(`/projects/${projectId}`)
  const timeline = page.locator('main')
  const taskRef = timeline.locator('.task-ref .item-ref-text', { hasText: `k-${taskId}` })
  await expect(timeline.locator('.item-ref-text', { hasText: `m-${milestoneId}` })).toBeVisible()
  await expect(timeline.locator('.item-ref-text', { hasText: `t-${todoId}` })).toBeVisible()
  if (!(await taskRef.isVisible())) {
    await timeline.locator('.todo-toggle').first().click()
  }
  await expect(taskRef).toBeVisible()
  expect(await timeline.locator('button .item-ref-text').count()).toBe(0)
  await screenshot(page, 'de-hell-zeitachse-kennungen')

  // The task row sits between the icon and the title on the screen.
  const refBox = (await taskRef.boundingBox())!
  const titleBox = (await timeline.getByRole('button', { name: /Kennungs-Task/ }).first().boundingBox())!
  expect(refBox.x + refBox.width).toBeLessThanOrEqual(titleBox.x + 1)

  // A double-click marks the whole reference, with its prefix, and the drawer and the dialog stay shut.
  await taskRef.dblclick()
  expect(await selection(page)).toBe(`k-${taskId}`)
  await page.waitForTimeout(300)
  await expect(page.locator('wa-drawer[open], wa-dialog[open]')).toHaveCount(0)
  await taskRef.click()
  await page.waitForTimeout(300)
  await expect(page.locator('wa-drawer[open], wa-dialog[open]')).toHaveCount(0)

  // The todo and the milestone: one click marks the whole reference and the head does not toggle.
  const todoRef = timeline.locator('.item-ref-text', { hasText: `t-${todoId}` })
  await todoRef.dblclick()
  expect(await selection(page)).toBe(`t-${todoId}`)

  // Kanban card: the reference is in the first row, the todo has its own line; a double-click opens no edit dialog.
  await page.goto(`/projects/${projectId}/kanban`)
  const cardRef = page.locator('.task-card .item-ref-text', { hasText: `k-${taskId}` })
  await expect(cardRef).toBeVisible()
  await expect(page.locator('.task-card-todo')).toContainText('Kennungs-ToDo')
  await screenshot(page, 'de-hell-kanban-kennung')
  await cardRef.dblclick()
  expect(await selection(page)).toBe(`k-${taskId}`)
  await page.waitForTimeout(300)
  await expect(page.locator('wa-dialog[open]')).toHaveCount(0)

  // Task details: in front of the line with milestone and todo.
  await page.getByRole('button', { name: 'Kennungs-Task' }).first().click()
  const drawer = page.locator('wa-drawer.task-drawer[open]')
  await expect(drawer.locator('[data-drawer-description] .item-ref-text')).toHaveText(`k-${taskId}`)
  await expect(drawer.locator('[data-drawer-description]')).toContainText('Kennungs-Meilenstein · Kennungs-ToDo')
  await screenshot(page, 'de-hell-detail-kennung')
  await page.keyboard.press('Escape')

  // ToDo list: in front of the milestone name.
  await page.goto(`/projects/${projectId}/todos`)
  await expect(page.locator('.todos-sub .item-ref-text', { hasText: `t-${todoId}` })).toBeVisible()
  await screenshot(page, 'de-hell-todo-liste-kennung')

  // ToDo focus: next to the status.
  await page.goto(`/projects/${projectId}?todo=${todoId}&focus=1`)
  await expect(page.locator('.todo-focus .item-ref-text', { hasText: `t-${todoId}` })).toBeVisible()
  await expect(page.locator('.todo-focus .task-ref .item-ref-text')).toHaveText(`k-${taskId}`)

  // Not on «Meine Tasks»: the whole row is a link there.
  await page.goto('/my-tasks')
  await expect(page.getByRole('heading', { level: 1 })).toBeVisible()
  await page.waitForTimeout(1500)
  await expect(page.locator('main .item-ref-text')).toHaveCount(0)

  // Dark and narrow, for the pictures.
  await page.setViewportSize({ width: 390, height: 844 })
  await page.emulateMedia({ colorScheme: 'dark' })
  await page.goto(`/projects/${projectId}`)
  const darkRef = page.locator('main .item-ref-text', { hasText: `k-${taskId}` })
  if (!(await darkRef.isVisible())) {
    await page.locator('main .todo-toggle').first().click()
  }
  await expect(darkRef).toBeVisible()
  await screenshot(page, 'de-dunkel-390-zeitachse-kennungen')
  await page.goto(`/projects/${projectId}/kanban`)
  await expect(page.locator('.task-card .item-ref-text')).toBeVisible()
  await screenshot(page, 'de-dunkel-390-kanban-kennung')
})
