import { mkdirSync } from 'node:fs'
import { join } from 'node:path'
import { expect, test } from '@playwright/test'
import type { Page } from '@playwright/test'
import { artisan, enterCode, freshTotp, login, PASSWORD, resetThrottles, TOTP_SECRET } from './support/helpers'

/**
 * Auftrag 121 F in the real interface (rule R1): the magnifier is a prefix in the search fields (Dokumente, agent list,
 * project list of an agent), a date typed only in part is flagged at the field and cannot be saved (X1), and a message
 * stays at least 9 seconds (X3). Pictures go to next-work/abnahme/121 (the folder is not in Git).
 */
const SCREENSHOT_DIR = process.env.SCREENSHOTS_DIR ?? join(process.cwd(), '..', 'next-work', 'abnahme', '121')

async function screenshot(page: Page, name: string): Promise<void> {
  mkdirSync(SCREENSHOT_DIR, { recursive: true })
  await page.addStyleTag({ content: '#nuxt-devtools-anchor { display: none !important; }' })
  await page.waitForTimeout(300)
  await page.screenshot({ path: join(SCREENSHOT_DIR, `${name}.png`) })
}

async function signIn(page: Page): Promise<void> {
  resetThrottles()
  await login(page, 'admin@e2e.test', PASSWORD)
  await enterCode(page, await freshTotp(TOTP_SECRET))
  await expect(page).toHaveURL(/\/$/)
}

function seedProject(name: string): string {
  return artisan('tinker', `--execute=${[
    `$admin = App\\Models\\User::where("email", "admin@e2e.test")->first();`,
    `$project = App\\Models\\Project::factory()->withMember($admin, App\\Enums\\ProjectRole::OWNER)->create(["name" => "${name}"]);`,
    `echo "PROJECT:" . $project->id;`
  ].join(' ')}`).split('PROJECT:')[1]!.trim()
}

/** The magnifier sits left of the text: its box ends before the text area of the input starts. */
async function expectMagnifierAsPrefix(page: Page, field: ReturnType<Page['locator']>): Promise<void> {
  const icon = await field.locator('wa-icon[name="magnifying-glass"]').boundingBox()
  const input = await field.locator('input').boundingBox()

  expect(icon).not.toBeNull()
  expect(input).not.toBeNull()
  expect(icon!.x + icon!.width).toBeLessThanOrEqual(input!.x + 1)
}

test.describe('Auftrag 121 F im Browser', () => {
  test.beforeEach(async ({ page }) => {
    await signIn(page)
  })

  test('Lupe als Präfix in Dokumente, Agentenliste und Projektliste', async ({ page }) => {
    const id = seedProject(`Suche ${Date.now().toString(36)}`)
    artisan('tinker', `--execute=${[
      `foreach (range(1, 7) as $i) { App\\Models\\User::factory()->agent()->create(["name" => "Suchagent " . $i]); }`,
      `foreach (range(1, 7) as $i) { App\\Models\\Project::factory()->create(["name" => "Suchprojekt " . $i]); }`
    ].join(' ')}`)

    await page.goto(`/projects/${id}/documents`)
    const documents = page.locator('.documents-search')
    await expect(documents).toBeVisible()
    await expectMagnifierAsPrefix(page, documents)
    await screenshot(page, 'de-lupe-dokumente')

    await page.goto('/admin/agents')
    const agents = page.locator('.agent-search')
    await expect(agents).toBeVisible()
    await expectMagnifierAsPrefix(page, agents)
    await screenshot(page, 'de-lupe-agentenliste')

    const link = page.locator('.agent-row a').first()
    await link.click()
    const projects = page.locator('main wa-input[type=search]').first()
    await expect(projects).toBeVisible()
    await projects.scrollIntoViewIfNeeded()
    await expectMagnifierAsPrefix(page, projects)
    await screenshot(page, 'de-lupe-projektliste')
  })

  test('Datum nur mit Monat: Fehler am Feld, Speichern gesperrt, danach geht es wieder', async ({ page }) => {
    const id = seedProject(`Datum ${Date.now().toString(36)}`)
    await page.goto(`/projects/${id}`)
    await page.getByRole('button', { name: 'Milestone anlegen' }).first().click()

    const dialog = page.locator('wa-dialog[open]')
    await dialog.locator('wa-input[name=title] input').fill('Mit Datum')
    const date = dialog.locator('wa-input[name=dueDate] input')
    await date.click()
    // Only the month is typed: the field is partly filled and has no value.
    await page.keyboard.type('12')

    // «Speichern» right away: leaving the field flags the date, the form is not sent.
    await dialog.getByRole('button', { name: 'Speichern' }).click()
    await expect(dialog.locator('wa-input[name=dueDate] [data-form-error]')).toContainText('unvollständig')
    // Saving is blocked: the dialog stays open and nothing was saved.
    await expect(dialog).toHaveAttribute('open', '')
    await expect(page.locator('wa-toast-item')).toHaveCount(0)
    await screenshot(page, 'de-datum-unvollstaendig')

    // Completed: the error goes and saving works.
    await date.click()
    await page.keyboard.press('Home')
    await page.keyboard.type('18122026')
    await expect(dialog.locator('wa-input[name=dueDate] [data-form-error]')).toHaveCount(0)
    await dialog.getByRole('button', { name: 'Speichern' }).click()
    await expect(page.locator('wa-dialog[open]')).toHaveCount(0)
    await expect(page.locator('wa-toast-item', { hasText: 'Milestone gespeichert' })).toBeVisible()
  })

  test('Meldung bleibt mindestens 9 Sekunden stehen', async ({ page }) => {
    const id = seedProject(`Meldung ${Date.now().toString(36)}`)
    await page.goto(`/projects/${id}/settings`)
    const card = page.locator('wa-card', { hasText: 'KI-Kontext' })
    await card.locator('wa-textarea textarea').fill('Text')
    await card.getByRole('button', { name: 'Speichern' }).click()

    const toast = page.locator('wa-toast-item', { hasText: 'gespeichert' })
    await expect(toast).toBeVisible()
    const shown = Date.now()
    // The pointer over a message holds its countdown: take it away.
    await page.mouse.move(5, 300)
    await screenshot(page, 'de-meldung-offen')

    await page.waitForTimeout(Math.max(0, 8000 - (Date.now() - shown)))
    await expect(toast).toBeVisible()
    await expect(toast).toHaveCount(0, { timeout: 15_000 })
    expect(Date.now() - shown).toBeGreaterThanOrEqual(9000)
  })
})
