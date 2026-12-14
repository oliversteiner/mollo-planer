import { mkdirSync } from 'node:fs'
import { join } from 'node:path'
import { expect, test } from '@playwright/test'
import type { Page } from '@playwright/test'
import { artisan, enterCode, expectAtMostOneDialog, freshTotp, login, PASSWORD, resetThrottles, TOTP_SECRET } from './support/helpers'

/**
 * Ideas per project (Auftrag 90): the project filter on «Ideen», editing an idea (project, shown to the project, status),
 * the menu entry «Ideen» of a project with its number, and the hint on the tasks that ideas are hidden.
 * Screenshots for the review (rule R1) go to next-work/abnahme/90 of the main working copy, never into Git.
 */
const SCREENSHOT_DIR = process.env.SCREENSHOTS_DIR ?? join(process.cwd(), '..', 'next-work', 'abnahme', '90')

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

test.describe('ideas per project', () => {
  test('filter, edit, menu entry of the project, hint on the tasks', async ({ page }) => {
    test.setTimeout(180_000)
    const stamp = Date.now().toString(36)

    // The seeded project 1 and a second one; three ideas of the admin; a task with the status idea in project 1.
    artisan('tinker', `--execute=${[
      `$admin = App\\Models\\User::where("email", "admin@e2e.test")->first();`,
      `$second = App\\Models\\Project::factory()->create(["name" => "E2E Ideen B ${stamp}"]);`,
      `App\\Models\\Idea::factory()->create(["user_id" => $admin->id, "project_id" => 1, "visible_to_project" => true, "title" => "Idee A ${stamp}"]);`,
      `App\\Models\\Idea::factory()->create(["user_id" => $admin->id, "title" => "Idee B ${stamp}"]);`,
      `App\\Models\\Idea::factory()->create(["user_id" => $admin->id, "project_id" => $second->id, "title" => "Idee C ${stamp}"]);`,
      `$todo = App\\Models\\Todo::whereHas("milestone", fn ($q) => $q->where("project_id", 1))->first() ?? App\\Models\\Todo::factory()->for(App\\Models\\Milestone::factory()->for(App\\Models\\Project::find(1))->create())->create();`,
      `App\\Models\\Task::factory()->for($todo)->create(["status" => App\\Enums\\TaskStatus::IDEA, "title" => "Task-Idee ${stamp}"]);`
    ].join(' ')}`)

    await signIn(page)
    await page.goto('/ideas?filter=all')

    const a = page.locator('wa-card', { hasText: `Idee A ${stamp}` })
    const b = page.locator('wa-card', { hasText: `Idee B ${stamp}` })
    const c = page.locator('wa-card', { hasText: `Idee C ${stamp}` })

    await expect(a).toBeVisible()
    await expect(b).toBeVisible()
    await expect(c).toBeVisible()
    await screenshot(page, 'de-ideen-mit-projektfilter')

    // The filter: below eight projects it is checkboxes; the choice stays in the address.
    const filter = page.locator('.ideas-projects')

    await expect(filter.locator('wa-checkbox').first()).toBeVisible()
    await filter.locator('wa-checkbox', { hasText: `E2E Ideen B ${stamp}` }).click()
    await expect(page).toHaveURL(/projects=\d+/)
    await expect(c).toBeVisible()
    await expect(a).toHaveCount(0)
    await expect(b).toHaveCount(0)
    await screenshot(page, 'de-filter-ein-projekt')

    // Reload keeps the filter.
    await page.reload()
    await expect(page.locator('wa-card', { hasText: `Idee C ${stamp}` })).toBeVisible()
    await expect(page.locator('wa-card', { hasText: `Idee A ${stamp}` })).toHaveCount(0)

    // Edit B: project 1, shown to the project. One dialog, no dialog above a dialog.
    await page.goto('/ideas?filter=all')
    await b.getByRole('button', { name: 'Idee bearbeiten' }).click()
    const dialog = page.locator('wa-dialog[open]')

    await expect(dialog).toHaveCount(1)
    await expectAtMostOneDialog(page)
    await expect(dialog.locator('wa-switch')).toHaveAttribute('disabled', '')
    await dialog.locator('wa-select').first().click()
    await page.locator('wa-option', { hasText: 'E2E Dokumente' }).first().click()
    await expect(dialog.locator('wa-switch')).not.toHaveAttribute('disabled', '')
    // The host is as wide as the dialog; the control sits at its start.
    await dialog.locator('wa-switch').click({ position: { x: 20, y: 12 } })
    await expect(dialog.locator('wa-switch')).toHaveJSProperty('checked', true)
    await screenshot(page, 'de-idee-bearbeiten')
    await dialog.getByRole('button', { name: 'Speichern' }).click()
    await expect(page.locator('wa-dialog[open]')).toHaveCount(0)
    await expect(b).toContainText('Fürs Projekt sichtbar')

    // The menu entry of the project: «Ideen» with the number, the list of the project only.
    await page.goto('/projects/1')
    const tab = page.locator('.project-tab', { hasText: 'Ideen' })

    await expect(tab).toBeVisible()
    await expect(tab.locator('wa-badge')).toHaveText(/^\s*2\s*$/)
    await tab.click()
    await expect(page).toHaveURL(/\/projects\/1\/ideas$/)
    await expect(page.locator('wa-card', { hasText: `Idee A ${stamp}` })).toBeVisible()
    await expect(page.locator('wa-card', { hasText: `Idee B ${stamp}` })).toBeVisible()
    await expect(page.locator('wa-card', { hasText: `Idee C ${stamp}` })).toHaveCount(0)
    await expect(page.locator('.ideas-projects')).toHaveCount(0)
    await screenshot(page, 'de-projekt-ideen')

    // The link to the tasks with the status idea.
    await page.getByRole('link', { name: /Tasks mit Status Idee \(\d+\)/ }).click()
    await expect(page).toHaveURL(/\/projects\/1\/kanban\?ideas=1/)
    await expect(page.getByText(`Task-Idee ${stamp}`)).toBeVisible()

    // The hint with the number when ideas are hidden on the tasks.
    await page.evaluate(() => localStorage.setItem('mollo.kanban.showIdeas', '0'))
    await page.goto('/projects/1/kanban')
    const hint = page.locator('[data-help="kanban-hidden-hint"]')

    await expect(hint).toContainText(/\d+ Ideen? ausgeblendet/)
    await screenshot(page, 'de-tasks-hinweis')
    await hint.getByRole('button', { name: 'Anzeigen' }).click()
    await expect(page.getByText(`Task-Idee ${stamp}`)).toBeVisible()
  })
})
