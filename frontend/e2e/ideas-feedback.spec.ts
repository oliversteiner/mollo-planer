import { mkdirSync } from 'node:fs'
import { join } from 'node:path'
import { expect, test } from '@playwright/test'
import type { Page } from '@playwright/test'
import { artisan, enterCode, freshTotp, login, PASSWORD, resetThrottles, TOTP_SECRET } from './support/helpers'

/**
 * Ideas and trash (Auftrag 121 D): a message with «Zeigen» when an idea leaves the list, an optional reason when an own
 * idea is discarded, the switch «Fürs Projekt sichtbar» in the idea dialog of the assistant, the focus in the title.
 * Screenshots for the review (rule R1) go to next-work/abnahme/121 of the main working copy, never into Git.
 */
const SCREENSHOT_DIR = process.env.SCREENSHOTS_DIR ?? join(process.cwd(), '..', 'next-work', 'abnahme', '121')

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

function ideas(titles: string[], project: string | null = null): string {
  const out = artisan('tinker', `--execute=${[
    `$admin = App\\Models\\User::where("email", "admin@e2e.test")->first();`,
    project ? `$project = App\\Models\\Project::factory()->withMember($admin, App\\Enums\\ProjectRole::OWNER)->create(["name" => "${project}"]);` : '',
    ...titles.map(title => `App\\Models\\Idea::factory()->create(["user_id" => $admin->id, "title" => "${title}"${project ? ', "project_id" => $project->id' : ''}]);`),
    project ? 'echo $project->id;' : ''
  ].join(' ')}`).trim().split(/\s+/).at(-1)!

  return out
}

test.describe('ideas feedback', () => {
  test('discarding asks an optional reason; the message offers «Zeigen» and marks the card', async ({ page }) => {
    const title = `Podcast ${Date.now().toString(36)}`

    ideas([title])
    await signIn(page)
    await page.goto('/ideas?filter=open')
    const card = page.locator('wa-card', { hasText: title })

    await card.getByRole('button', { name: 'Verwerfen' }).click()
    await expect(card.getByLabel('Grund (optional)')).toBeVisible()
    await screenshot(page, 'de-idee-verwerfen-grund')
    await card.getByLabel('Grund (optional)').fill('Zu gross für dieses Jahr')
    await card.getByRole('button', { name: 'Verwerfen' }).click()

    await expect(page.getByText(`Idee «${title}» verworfen.`).first()).toBeVisible()
    await screenshot(page, 'de-idee-verworfen-meldung')
    await page.getByRole('button', { name: 'Zeigen', exact: true }).click()
    const shown = page.locator('wa-card', { hasText: title })

    await expect(shown).toBeVisible()
    await expect(shown).toContainText('Grund: Zu gross für dieses Jahr')
    await expect(shown).toHaveClass(/idea-highlight/)
    await screenshot(page, 'de-idee-verworfen-gezeigt')

    await shown.getByRole('button', { name: 'Wieder öffnen' }).click()
    await expect(page.getByText(`Idee «${title}» wieder geöffnet.`).first()).toBeVisible()
    await expect(page.getByText('Keine verworfenen Ideen')).toBeVisible()
    await expect(page.getByRole('button', { name: 'Alle zeigen' })).toBeVisible()
    await screenshot(page, 'de-idee-wieder-geoeffnet-leer')
  })

  test('restoring an idea from the trash says what came back and shows it', async ({ page }) => {
    const title = `Weg ${Date.now().toString(36)}`
    const name = `Projekt ${Date.now().toString(36)}`

    ideas([title], name)
    await signIn(page)
    await page.goto('/ideas?filter=open')
    await page.locator('wa-card', { hasText: title }).getByRole('button', { name: `Aktionen für «${title}»` }).click()
    await page.getByRole('menuitem', { name: 'Löschen' }).click()
    await page.goto('/trash')
    const entry = page.locator('li', { hasText: title })

    await expect(entry).toContainText(name)
    await screenshot(page, 'de-papierkorb-idee-projekt')
    await entry.getByRole('button', { name: 'Wiederherstellen' }).click()
    await expect(page.getByText(`Idee «${title}» wiederhergestellt.`).first()).toBeVisible()
    await screenshot(page, 'de-papierkorb-wiederhergestellt-meldung')
    await page.getByRole('button', { name: 'Zeigen' }).click()
    await expect(page.locator('wa-card', { hasText: title })).toHaveClass(/idea-highlight/)
  })

  test('the idea dialog has the focus in the title; from the assistant it has the switch «Fürs Projekt sichtbar»', async ({ page }) => {
    const name = `Apéro ${Date.now().toString(36)}`
    const id = ideas([], name)

    artisan('tinker', `--execute=${[
      `$admin = App\\Models\\User::where("email", "admin@e2e.test")->first();`,
      `$draft = json_encode(["format" => "planer-v2", "excerpt" => true, "project" => (object) [], "milestones" => [["id" => "m-new-1", "title" => "Vorbereitung", "todos" => [["id" => "t-new-1", "title" => "Fotowand", "tasks" => [["id" => "k-new-1", "title" => "Stoff", "status" => "planned"]]]]]]]);`,
      `App\\Models\\Idea::factory()->create(["user_id" => $admin->id, "project_id" => ${id}, "title" => "Fotowand ${name}", "draft" => $draft]);`
    ].join(' ')}`)
    const ideaId = artisan('tinker', `--execute=echo App\\Models\\Idea::where("title", "Fotowand ${name}")->value("id");`).trim().split(/\s+/).at(-1)!

    await signIn(page)
    await page.goto('/ideas?filter=open')
    await page.getByRole('button', { name: 'Neue Idee' }).first().click()
    await expect(page.locator('wa-dialog[open]').getByLabel('Titel')).toBeFocused()
    await screenshot(page, 'de-idee-dialog-fokus-titel')
    await page.keyboard.press('Escape')

    await page.goto(`/assistant?idea=${ideaId}`)
    await page.getByRole('button', { name: 'In Ideen ablegen' }).click()
    const dialog = page.locator('wa-dialog[open]')

    await expect(dialog.getByText('Fürs Projekt sichtbar')).toBeVisible()
    await expect(dialog.getByLabel('Titel')).toBeFocused()
    await screenshot(page, 'de-assistent-idee-dialog-schalter')
  })
})
