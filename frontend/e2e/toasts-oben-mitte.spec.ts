import { mkdirSync } from 'node:fs'
import { join } from 'node:path'
import { expect, test } from '@playwright/test'
import type { Page } from '@playwright/test'
import { artisan, enterCode, freshTotp, login, PASSWORD, resetThrottles, TOTP_SECRET } from './support/helpers'

/**
 * Auftrag 131 in the real interface (rule R1): all messages are at the top centre, on the page and inside a dialog,
 * above the dialog, with and without a button; the button can be pressed. Pictures (light and dark, narrow phone and
 * iPad width) go to next-work/abnahme/131 (the folder is not in Git).
 */
const SCREENSHOT_DIR = process.env.SCREENSHOTS_DIR ?? join(process.cwd(), '..', 'next-work', 'abnahme', '131')

const sizes = [
  { name: '390', width: 390, height: 844 },
  { name: 'ipad', width: 820, height: 1180 }
]

async function screenshot(page: Page, name: string): Promise<void> {
  mkdirSync(SCREENSHOT_DIR, { recursive: true })
  await page.addStyleTag({ content: '#nuxt-devtools-anchor { display: none !important; }' })
  await page.waitForTimeout(400)
  await page.screenshot({ path: join(SCREENSHOT_DIR, `${name}.png`) })
}

/** The message is at the top, in the middle of the window, and the pointer finds it (nothing lies over it). */
async function expectAtTopCentre(page: Page, item: ReturnType<Page['locator']>): Promise<void> {
  await expect(item).toBeVisible()
  const box = (await item.boundingBox())!
  const width = page.viewportSize()!.width

  expect(box.y).toBeLessThan(80)
  expect(Math.abs(box.x + box.width / 2 - width / 2)).toBeLessThan(4)
  expect(box.x).toBeGreaterThanOrEqual(0)
  expect(box.x + box.width).toBeLessThanOrEqual(width)

  const covered = await item.evaluate((element) => {
    const rect = element.getBoundingClientRect()
    const top = document.elementFromPoint(rect.x + rect.width / 2, rect.y + rect.height / 2)

    return !(top === element || element.contains(top) || top?.closest('wa-toast-item') === element)
  })
  expect(covered).toBe(false)
}

for (const size of sizes) {
  for (const scheme of ['light', 'dark'] as const) {
    test(`messages at the top centre: ${size.name}, ${scheme}`, async ({ page }) => {
      test.setTimeout(120_000)
      await page.context().grantPermissions(['clipboard-read', 'clipboard-write'], { origin: 'http://localhost:3100' })
      await page.setViewportSize({ width: size.width, height: size.height })
      await page.emulateMedia({ colorScheme: scheme })

      const name = `Meldung ${size.name} ${scheme} ${Date.now().toString(36)}`
      const id = artisan('tinker', `--execute=${[
        `$admin = App\\Models\\User::where("email", "admin@e2e.test")->first();`,
        `$project = App\\Models\\Project::factory()->withMember($admin, App\\Enums\\ProjectRole::OWNER)->create(["name" => "${name}"]);`,
        `$milestone = App\\Models\\Milestone::factory()->create(["project_id" => $project->id]);`,
        `$todo = App\\Models\\Todo::factory()->create(["milestone_id" => $milestone->id]);`,
        `App\\Models\\Task::factory()->create(["todo_id" => $todo->id, "title" => "Toast-Task"]);`,
        `echo $project->id;`
      ].join(' ')}`).trim().split(/\s+/).at(-1)!

      resetThrottles()
      await login(page, 'admin@e2e.test', PASSWORD)
      await enterCode(page, await freshTotp(TOTP_SECRET))
      await expect(page).toHaveURL(/\/$/)
      const prefix = `de-${scheme}-${size.name}`

      // Without a button: the AI context is saved.
      await page.goto(`/projects/${id}/settings`)
      const card = page.locator('wa-card', { hasText: 'KI-Kontext' })
      await card.locator('wa-textarea textarea').fill('Text')
      await card.getByRole('button', { name: 'Speichern' }).click()
      const plain = page.locator('wa-toast-item', { hasText: 'gespeichert' })
      await expectAtTopCentre(page, plain)
      await screenshot(page, `${prefix}-meldung-ohne-taste`)
      await expect(plain).toHaveCount(0, { timeout: 20_000 })

      // With a button: removing the file is undone from the message.
      await card.locator('input[type=file]').setInputFiles({ name: 'kontext.md', mimeType: 'text/markdown', buffer: Buffer.from('Ziele.') })
      await expect(card.getByText('kontext.md')).toBeVisible()
      await card.getByRole('button', { name: 'Datei entfernen' }).click()
      const withButton = page.locator('wa-toast-item', { has: page.getByRole('button', { name: 'Rückgängig' }) })
      await expectAtTopCentre(page, withButton)
      await screenshot(page, `${prefix}-meldung-mit-taste`)
      await withButton.getByRole('button', { name: 'Rückgängig' }).click()
      await expect(card.getByText('kontext.md')).toBeVisible()

      // Inside a side panel: sharing a task copies it, the message is shown above the panel.
      await page.goto(`/projects/${id}/kanban`)
      await page.getByText('Toast-Task').first().click()
      const drawer = page.locator('wa-drawer.task-drawer[open]')
      await drawer.getByRole('button', { name: 'Share' }).first().click()
      await page.getByRole('menuitem', { name: 'Notizen' }).click()
      const inPanel = page.locator('wa-toast-item', { hasText: 'Zwischenablage' })
      await expectAtTopCentre(page, inPanel)
      expect(await inPanel.evaluate(element => element.closest('wa-drawer, wa-dialog') !== null)).toBe(true)
      await screenshot(page, `${prefix}-meldung-in-schublade`)
    })
  }
}
