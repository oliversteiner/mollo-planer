import { mkdirSync } from 'node:fs'
import { join } from 'node:path'
import { expect, test } from '@playwright/test'
import type { Page } from '@playwright/test'
import { artisan, enterCode, expectAtMostOneDialog, freshTotp, login, PASSWORD, resetThrottles, TOTP_SECRET } from './support/helpers'

/**
 * A new project from a proposal without labels takes the labels of a template chosen in the dialog (Auftrag 147).
 * Screenshots for the review (rule R1) go to next-work/abnahme/147 of the main working copy, never into Git.
 */
const SCREENSHOT_DIR = process.env.SCREENSHOTS_DIR ?? join(process.cwd(), '..', 'next-work', 'abnahme', '147')

async function screenshot(page: Page, name: string): Promise<void> {
  mkdirSync(SCREENSHOT_DIR, { recursive: true })
  await page.screenshot({ path: join(SCREENSHOT_DIR, `${name}.png`) })
}

test('a proposal without labels takes those of a template into the new project', async ({ page, context }) => {
  test.setTimeout(120_000)
  const suffix = Date.now().toString(36)
  const title = `Label Core ${suffix}`
  const labelled = `Mit Labels ${suffix}`

  artisan('planer:sync-templates')
  artisan('tinker', `--execute=${[
    `$admin = App\\Models\\User::where("email", "admin@e2e.test")->first();`,
    `$agent = App\\Models\\User::factory()->agent()->create(["name" => "Ada"]);`,
    `$make = fn ($title, $labels) => App\\Models\\Idea::factory()->create(["user_id" => $agent->id, "addressed_to_user_id" => $admin->id, "kind" => App\\Enums\\IdeaKind::PROJECT, "title" => $title, "draft" => json_encode(["format" => "planer-v2", "revision" => 0, "excerpt" => true, "project" => ["name" => $title, "locale" => "de", "members" => []] + $labels, "milestones" => [["id" => "m-new-1", "title" => "Machbarkeit", "todos" => [["id" => "t-new-1", "title" => "Kern", "tasks" => [["id" => "k-new-1", "title" => "Schrift messen", "status" => "open"]]]]]]])]);`,
    `$make("${title}", []);`,
    `$make("${labelled}", ["labels" => [["key" => "eins", "color" => "blue"], ["key" => "zwei", "color" => "red"]]]);`
  ].join(' ')}`)

  resetThrottles()
  await login(page, 'admin@e2e.test', PASSWORD)
  await expect(page.getByRole('heading', { name: 'Zweiter Faktor' })).toBeVisible()
  await enterCode(page, await freshTotp(TOTP_SECRET))
  await expect(page).toHaveURL(/\/$/)

  const dialog = page.locator('wa-dialog[open]')
  const labels = dialog.locator('[data-testid="adopt-labels"]')
  // The marks «new» come with the answer of the server: the preview is complete.
  const previewed = () => expect(dialog.locator('.adopt-preview').getByText(/\b(Neu|New)\b/).first()).toBeVisible()
  const openDialog = async (name: string, button: string) => {
    await page.goto('/ideas?filter=for-me')
    await page.locator('wa-card', { hasText: name }).getByRole('button', { name: button }).click()
    await previewed()
  }
  const choose = async (template: string) => {
    await labels.getByRole('combobox').click()
    await labels.getByRole('option', { name: template }).click()
    await expect(dialog.getByText(/^\s*(Fehler|Bug)\s*$/)).toBeVisible()
    await previewed()
    await expect(labels.getByRole('option').first()).toBeHidden()
  }

  // The draft has labels: a line instead of the choice.
  await openDialog(labelled, 'Als Projekt anlegen')
  await expect(dialog.getByText('Labels aus dem Entwurf (2)')).toBeVisible()
  await expect(labels).toHaveCount(0)
  await page.setViewportSize({ width: 1440, height: 1000 })
  await screenshot(page, 'de-breit-labels-aus-entwurf')

  await context.addCookies([{ name: 'locale', value: 'en', url: page.url() }])
  for (const [width, height, size] of [[1440, 1000, 'breit'], [390, 844, 'schmal-390']] as const) {
    await page.setViewportSize({ width, height })
    await openDialog(title, 'Create as project')
    await choose('Software development')
    await screenshot(page, `en-${size}-vorlage`)
  }

  await context.addCookies([{ name: 'locale', value: 'de', url: page.url() }])
  await openDialog(title, 'Als Projekt anlegen')
  await choose('Softwareentwicklung')
  expect(await page.evaluate(() => document.scrollingElement!.scrollWidth - document.scrollingElement!.clientWidth)).toBe(0)
  await screenshot(page, 'de-schmal-390-vorlage')

  await page.setViewportSize({ width: 1440, height: 1000 })
  await openDialog(title, 'Als Projekt anlegen')
  await expect(labels).toBeVisible()
  await screenshot(page, 'de-breit-auswahl')
  await choose('Softwareentwicklung')
  await expectAtMostOneDialog(page)
  await screenshot(page, 'de-breit-vorlage')

  await dialog.getByRole('button', { name: 'Projekt anlegen' }).click()
  await expect(dialog).toHaveCount(0)
  // Adopted ideas go to the archive (Auftrag 110).
  await page.goto('/ideas?filter=archive')
  await page.locator('wa-card', { hasText: title }).getByRole('link', { name: title }).click()
  await expect(page).toHaveURL(/\/projects\/\d+/)
  await page.goto(`${new URL(page.url()).pathname}/settings`)
  await expect(page.getByText('Fehler', { exact: true }).first()).toBeVisible()
  await page.getByText('Fehler', { exact: true }).first().scrollIntoViewIfNeeded()
  await screenshot(page, 'de-breit-projekt-labels')
})

// An open proposal changes the first filter of every list of ideas: the tests after this one must not find it.
test.afterAll(() => {
  artisan('tinker', '--execute=App\\Models\\Idea::where("title", "like", "Mit Labels %")->orWhere("title", "like", "Label Core %")->delete();')
})
