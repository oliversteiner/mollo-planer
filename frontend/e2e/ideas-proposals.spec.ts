import { mkdirSync } from 'node:fs'
import { join } from 'node:path'
import { expect, test } from '@playwright/test'
import type { Page } from '@playwright/test'
import { artisan, enterCode, expectAtMostOneDialog, freshTotp, login, PASSWORD, resetThrottles, TOTP_SECRET } from './support/helpers'

/**
 * Proposals of agents on the page «Ideen» (Auftrag 84): adopt up to the new project, discard with a reason in the card,
 * an invalid draft, the narrow screen and the dark theme. The proposals come from tinker (the throwaway database).
 * Screenshots for the review (rule R1) go to next-work/abnahme/84 of the main working copy, never into Git.
 */
const SCREENSHOT_DIR = process.env.SCREENSHOTS_DIR ?? join(process.cwd(), '..', 'next-work', 'abnahme', '84')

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

/** An agent «name» proposes a project (draft as given, or valid) to the admin of the tests. */
function propose(agent: string, title: string, draftMember = ''): void {
  const member = draftMember ? `[["email" => "${draftMember}", "role" => "member"]]` : '[]'

  artisan('tinker', `--execute=${[
    `$agent = App\\Models\\User::factory()->agent()->create(["name" => "${agent}"]);`,
    `$admin = App\\Models\\User::where("email", "admin@e2e.test")->first();`,
    `$draft = json_encode(["format" => "planer-v2", "revision" => 0, "excerpt" => true, "project" => ["name" => "${title}", "locale" => "de", "members" => ${member}], "milestones" => [["id" => "m-new-1", "title" => "Start", "todos" => [["id" => "t-new-1", "title" => "Arbeit", "tasks" => [["id" => "k-new-1", "title" => "Erste Aufgabe", "status" => "open"]]]]]]]);`,
    `App\\Models\\Idea::factory()->create(["user_id" => $agent->id, "addressed_to_user_id" => $admin->id, "kind" => App\\Enums\\IdeaKind::PROJECT, "title" => "${title}", "draft" => $draft]);`
  ].join(' ')}`)
}

test.describe('proposals on the page Ideen', () => {
  test('adopt: preview in one dialog, then the new project; the card shows «Angenommen»', async ({ page }) => {
    const title = `Archiv ${Date.now().toString(36)}`

    propose('Ada', title)
    await signIn(page)
    await page.goto('/ideas')

    // «Für mich» is chosen and shows its number, the menu entry and the dashboard hint count too.
    const filter = page.locator('wa-button[aria-pressed="true"]', { hasText: 'Für mich' })

    await expect(filter).toHaveCount(1)
    await expect(filter.locator('wa-badge')).toHaveText(/^\s*\d+\s*$/)
    const card = page.locator('wa-card', { hasText: title })

    await expect(card).toContainText('Neues Projekt')
    await expect(card).toContainText('Vorschlag von Ada')
    await screenshot(page, 'de-vorschlaege-fuer-mich')

    await card.getByRole('button', { name: 'Als Projekt anlegen' }).click()
    const dialog = page.locator('wa-dialog[open]')

    await expect(dialog).toHaveCount(1)
    await expect(dialog.getByText('Du wirst Owner. Ada wird Mitglied mit der Rolle Agent.')).toBeVisible()
    await expect(dialog.getByRole('button', { name: 'Projekt anlegen' })).toBeEnabled()
    await expectAtMostOneDialog(page)
    await screenshot(page, 'de-vorschau-annehmen')

    await dialog.getByRole('button', { name: 'Projekt anlegen' }).click()
    await expect(page.locator('wa-dialog[open]')).toHaveCount(0)
    // Adopted ideas go to the archive (Auftrag 110).
    await expect(card).toHaveCount(0)
    await page.goto('/ideas?filter=archive')
    await expect(card).toContainText('Angenommen')
    await expect(card.getByRole('link', { name: title })).toBeVisible()
    await screenshot(page, 'de-angenommen')
  })

  test('discard: the reason is asked in the card, not in a dialog', async ({ page }) => {
    const title = `Verwerfen ${Date.now().toString(36)}`

    propose('Bea', title)
    await signIn(page)
    await page.goto('/ideas?filter=for-me')
    const card = page.locator('wa-card', { hasText: title })

    await card.getByRole('button', { name: 'Verwerfen', exact: true }).click()
    await expect(page.locator('wa-dialog[open]')).toHaveCount(0)
    await card.locator('wa-textarea').locator('textarea').fill('Passt nicht zur Planung')
    await screenshot(page, 'de-verwerfen-grund')
    await card.getByRole('button', { name: 'Vorschlag verwerfen' }).click()

    await expect(card).toContainText('Verworfen')
    await expect(card).toContainText('Grund: Passt nicht zur Planung')
  })

  test('an invalid draft is flagged and cannot be adopted', async ({ page }) => {
    const title = `Ungültig ${Date.now().toString(36)}`

    propose('Cem', title, 'niemand@e2e.test')
    await signIn(page)
    await page.goto('/ideas?filter=for-me')
    const card = page.locator('wa-card', { hasText: title })

    await expect(card).toContainText('Prüfen')
    await expect(card.getByRole('button', { name: 'Als Projekt anlegen' })).toBeDisabled()
    await screenshot(page, 'de-entwurf-ungueltig')
  })

  test('narrow screen and dark theme', async ({ page }) => {
    const title = `Schmal ${Date.now().toString(36)}`

    propose('Dan', title)
    await page.setViewportSize({ width: 390, height: 844 })
    await signIn(page)
    await page.goto('/ideas?filter=for-me')
    await expect(page.locator('wa-card', { hasText: title })).toBeVisible()
    await screenshot(page, 'de-schmal-390')

    await page.setViewportSize({ width: 1280, height: 900 })
    await page.emulateMedia({ colorScheme: 'dark' })
    await page.evaluate(() => document.documentElement.classList.add('wa-dark'))
    await screenshot(page, 'de-dunkel')
  })

  test('load more: eight per step, the button counts, the end has no button', async ({ page }) => {
    artisan('tinker', `--execute=${[
      '$admin = App\\Models\\User::where("email", "admin@e2e.test")->first();',
      'App\\Models\\Idea::factory()->count(23)->create(["user_id" => $admin->id, "status" => App\\Enums\\IdeaState::OPEN]);'
    ].join(' ')}`)
    await signIn(page)
    await page.goto('/ideas?filter=all')

    const more = page.locator('[data-load-more]')

    await expect(more).toBeVisible()
    // Eight, not ten: the query limit of the API allows no more (LIST_SIZE in idea/List.vue). The total includes the
    // proposals of the tests before, so it is read from the page.
    const shown = page.getByText(/^\d+ von \d+$/)

    await expect(shown).toHaveText(/^8 von \d+$/)
    const total = Number((await shown.textContent())!.trim().split(' ').at(-1))

    expect(total).toBeGreaterThanOrEqual(23)
    await expect(page.locator('wa-card')).toHaveCount(8)
    await more.scrollIntoViewIfNeeded()
    await screenshot(page, 'de-weitere-laden')

    for (let count = 16; count < total; count += 8) {
      await more.click()
      await expect(page.locator('wa-card')).toHaveCount(count)
      await expect(shown).toHaveText(`${count} von ${total}`)
    }
    await more.click()
    await expect(page.locator('wa-card')).toHaveCount(total)
    await expect(more).toHaveCount(0)

    // a filter starts again at the first page
    await page.locator('wa-button', { hasText: 'Offen' }).first().click()
    await expect(page.locator('wa-card')).toHaveCount(8)
  })
})
