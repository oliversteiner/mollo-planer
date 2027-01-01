import { mkdirSync } from 'node:fs'
import { join } from 'node:path'
import { expect, test } from '@playwright/test'
import type { Locator, Page } from '@playwright/test'
import { artisan, enterCode, freshTotp, login, PASSWORD, resetThrottles, TOTP_SECRET } from './support/helpers'

/**
 * The archive of ideas (Auftrag 110): archive and restore, «Als umgesetzt markieren» with a reference and with a todo,
 * the line that says with what, a link to an archived idea. Screenshots go to next-work/abnahme/110, never into Git.
 */
const SCREENSHOT_DIR = process.env.SCREENSHOTS_DIR ?? join(process.cwd(), '..', 'next-work', 'abnahme', '110')
const mark = Date.now().toString(36)
const project = `Festzelt ${mark}`
let ids: { project: string, todo: string, done: string }

async function screenshot(page: Page, name: string, fullPage = true): Promise<void> {
  mkdirSync(SCREENSHOT_DIR, { recursive: true })
  await page.screenshot({ path: join(SCREENSHOT_DIR, `${name}.png`), fullPage })
}

async function signIn(page: Page): Promise<void> {
  resetThrottles()
  await login(page, 'admin@e2e.test', PASSWORD)
  await expect(page.getByRole('heading', { name: 'Zweiter Faktor' })).toBeVisible()
  await enterCode(page, await freshTotp(TOTP_SECRET))
  await expect(page).toHaveURL(/\/$/)
}

const card = (page: Page, title: string): Locator => page.locator('wa-card', { hasText: title })

async function action(page: Page, title: string, name: string): Promise<void> {
  await card(page, title).getByRole('button', { name: `Aktionen für «${title}»` }).click()
  await page.getByRole('menuitem', { name }).click()
}

test.beforeAll(() => {
  const [projectId, todo, done] = artisan('tinker', `--execute=${[
    `$admin = App\\Models\\User::where("email", "admin@e2e.test")->first();`,
    `$project = App\\Models\\Project::factory()->withMember($admin, App\\Enums\\ProjectRole::OWNER)->create(["name" => "${project}"]);`,
    `$milestone = App\\Models\\Milestone::factory()->create(["project_id" => $project->id, "title" => "Aufbau"]);`,
    `$todo = App\\Models\\Todo::factory()->create(["milestone_id" => $milestone->id, "title" => "Beleuchtung planen"]);`,
    `foreach (["Lichterkette", "Wegweiser", "Getränkekarte"] as $title) { App\\Models\\Idea::factory()->create(["user_id" => $admin->id, "project_id" => $project->id, "title" => $title." ${mark}"]); }`,
    `$done = App\\Models\\Idea::factory()->create(["user_id" => $admin->id, "project_id" => $project->id, "title" => "Bühne ${mark}", "status" => "adopted", "adopted_at" => "2026-12-14 10:00:00", "archived_at" => "2026-12-14 10:00:00"]);`,
    `App\\Models\\Todo::factory()->create(["milestone_id" => $milestone->id, "title" => "Bühne mieten", "idea_id" => $done->id]);`,
    'echo $project->id." ".$todo->id." ".$done->id;'
  ].join(' ')}`).trim().split(/\s+/).slice(-3)

  ids = { project: projectId!, todo: todo!, done: done! }
})

test('an idea goes to the archive and comes back, and says with what it was implemented', async ({ page }) => {
  test.slow()
  await signIn(page)
  const list = `/projects/${ids.project}/ideas`

  await page.goto(`${list}?filter=open`)
  await expect(card(page, `Lichterkette ${mark}`)).toBeVisible()
  await expect(card(page, `Bühne ${mark}`)).toHaveCount(0)
  await screenshot(page, 'de-liste-offen')

  // To the archive, shown there, and back.
  await action(page, `Wegweiser ${mark}`, 'Archivieren')
  await expect(page.getByText(`Idee «Wegweiser ${mark}» archiviert.`).first()).toBeVisible()
  await expect(card(page, `Wegweiser ${mark}`)).toHaveCount(0)
  await page.getByRole('button', { name: 'Zeigen' }).click()
  await expect(page).toHaveURL(/filter=archive/)
  await expect(card(page, `Wegweiser ${mark}`)).toHaveClass(/idea-highlight/)
  await expect(card(page, `Wegweiser ${mark}`)).toContainText('Offen')
  await card(page, `Wegweiser ${mark}`).getByRole('button', { name: 'Wiederherstellen' }).click()
  await expect(card(page, `Wegweiser ${mark}`)).toHaveCount(0)

  // With a todo: title and id to choose from.
  await page.goto(`${list}?filter=open`)
  await action(page, `Lichterkette ${mark}`, 'Als umgesetzt markieren')
  const dialog = page.locator('wa-dialog[open]')

  await dialog.getByRole('combobox', { name: 'Umgesetzt mit ToDo' }).fill('Beleuchtung')
  await page.getByRole('option', { name: `Beleuchtung planen (t-${ids.todo})` }).click()
  await screenshot(page, 'de-dialog-umgesetzt', false)
  await dialog.getByRole('button', { name: 'Als umgesetzt markieren' }).click()
  await expect(page.getByText(`Idee «Lichterkette ${mark}» als umgesetzt markiert und archiviert.`).first()).toBeVisible()
  await expect(card(page, `Lichterkette ${mark}`)).toHaveCount(0)

  // Without anything the reason stands at the field; then with a reference.
  await action(page, `Getränkekarte ${mark}`, 'Als umgesetzt markieren')
  await dialog.getByRole('button', { name: 'Als umgesetzt markieren' }).click()
  await expect(dialog.getByText('Nenne, womit die Idee umgesetzt ist: ein ToDo oder einen Verweis.')).toBeVisible()
  await screenshot(page, 'de-dialog-ohne-angabe', false)
  await dialog.getByRole('textbox', { name: 'Verweis' }).fill('Auftrag 90')
  await dialog.getByRole('button', { name: 'Als umgesetzt markieren' }).click()
  await expect(dialog).toHaveCount(0)

  await page.goto(`${list}?filter=archive`)
  await expect(card(page, `Lichterkette ${mark}`)).toContainText(`in ToDo t-${ids.todo} Beleuchtung planen`)
  await expect(card(page, `Getränkekarte ${mark}`)).toContainText('mit Auftrag 90')
  await expect(card(page, `Bühne ${mark}`)).toContainText('Umgesetzt am 14.12.2026 in ToDo')
  await screenshot(page, 'de-archiv')
  await page.emulateMedia({ colorScheme: 'dark' })
  await page.evaluate(() => document.documentElement.classList.add('wa-dark'))
  await screenshot(page, 'de-archiv-dunkel')
  await page.evaluate(() => document.documentElement.classList.remove('wa-dark'))
  await page.emulateMedia({ colorScheme: 'light' })
  await page.setViewportSize({ width: 390, height: 844 })
  await screenshot(page, 'de-archiv-schmal-390')
  await page.setViewportSize({ width: 1280, height: 720 })

  // «Angenommen» is empty and leads to the archive.
  await page.goto(`${list}?filter=adopted`)
  await page.getByRole('button', { name: 'Archiv zeigen' }).click()
  await expect(card(page, `Bühne ${mark}`)).toBeVisible()

  // A link names only the id and finds the archived idea.
  await page.goto(`/ideas?idea=${ids.done}`)
  await expect(card(page, `Bühne ${mark}`)).toHaveClass(/idea-highlight/)
})

test('an open proposal is marked as implemented by its recipient, not by its author', async ({ page }) => {
  artisan('tinker', `--execute=${[
    `$admin = App\\Models\\User::where("email", "admin@e2e.test")->first();`,
    `$other = App\\Models\\User::factory()->create(["name" => "Paula ${mark}"]);`,
    `App\\Models\\Project::find(${ids.project})->members()->attach($other, ["role" => "member"]);`,
    `foreach ([["Von mir", $admin, $other], ["An mich", $other, $admin]] as [$title, $from, $to]) { App\\Models\\Idea::factory()->create(["user_id" => $from->id, "addressed_to_user_id" => $to->id, "kind" => "plan", "project_id" => ${ids.project}, "title" => $title." ${mark}"]); }`
  ].join(' ')}`)
  await signIn(page)
  await page.goto(`/projects/${ids.project}/ideas?filter=open`)

  const entries = async (title: string): Promise<string[]> => {
    await card(page, title).getByRole('button', { name: `Aktionen für «${title}»` }).click()
    await expect(page.getByRole('menuitem', { name: 'Archivieren' })).toBeVisible()
    await card(page, title).scrollIntoViewIfNeeded()
    await screenshot(page, title.startsWith('Von') ? 'de-vorschlag-von-mir' : 'de-vorschlag-an-mich', false)
    const names = (await page.getByRole('menuitem').allTextContents()).map(name => name.trim())
    await page.keyboard.press('Escape')
    await expect(page.getByRole('menuitem', { name: 'Archivieren' })).toHaveCount(0)

    return names
  }

  expect(await entries(`Von mir ${mark}`)).toEqual(['Archivieren', 'Löschen'])
  expect(await entries(`An mich ${mark}`)).toEqual(['Als umgesetzt markieren', 'Archivieren'])
})

test('the archive in English', async ({ page }) => {
  await signIn(page)
  await page.context().addCookies([{ name: 'locale', value: 'en', url: page.url() }])
  await page.goto(`/projects/${ids.project}/ideas?filter=archive`)
  await expect(card(page, `Bühne ${mark}`)).toContainText('Implemented on')
  await screenshot(page, 'en-archiv')
})
