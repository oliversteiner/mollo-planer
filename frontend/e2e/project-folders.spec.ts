import { mkdirSync } from 'node:fs'
import { tmpdir } from 'node:os'
import { join } from 'node:path'
import type { Page } from '@playwright/test'
import { expect, test } from '@playwright/test'
import { artisan, enterCode, expectAtMostOneDialog, freshTotp, login, PASSWORD, resetThrottles, TOTP_SECRET } from './support/helpers'

/**
 * The sidebar with many projects and long names, and the personal folders for projects (Auftrag 117). Test data only, in the
 * throwaway database of the browser tests. Screenshots (R1) go to SCREENSHOTS_DIR, never into the repository.
 */
const SHOTS = process.env.SCREENSHOTS_DIR ?? join(tmpdir(), 'mollo-planer-project-folders')
const LONG = 'Umbau Praxisräume Lindenhof mit Empfangsbereich und Wartezi'

test.setTimeout(120_000)

/** An account of its own, so the folders and the many projects disturb no other test. */
function seed(key: string, names: string[], archived: string[] = []): { email: string, ids: string[] } {
  const email = `ordner-${key}-${Date.now().toString(36)}@e2e.test`
  const list = (values: string[]) => `[${values.map(value => `"${value}"`).join(',')}]`
  const out = artisan('tinker', `--execute=${[
    `$admin = App\\Models\\User::where("email", "member@e2e.test")->first();`,
    `$u = $admin->replicate(); $u->email = "${email}"; $u->name = "Olga Ordner"; $u->save();`,
    `$ids = [];`,
    `foreach (${list(names)} as $n) { $ids[] = App\\Models\\Project::factory()->withMember($u, App\\Enums\\ProjectRole::OWNER)->create(["name" => $n])->id; }`,
    `foreach (${list(archived)} as $n) { $p = App\\Models\\Project::factory()->withMember($u, App\\Enums\\ProjectRole::OWNER)->create(["name" => $n]); $p->forceFill(["archived_at" => now()])->save(); }`,
    `echo "IDS:" . implode(",", $ids) . ":END";`
  ].join(' ')}`)

  return { email, ids: out.split('IDS:')[1]!.split(':END')[0]!.split(',') }
}

async function signIn(page: Page, email: string): Promise<void> {
  resetThrottles()
  await login(page, email, PASSWORD)
  await expect(page.getByRole('heading', { name: 'Zweiter Faktor' })).toBeVisible()
  await enterCode(page, await freshTotp(TOTP_SECRET))
  await expect(page).toHaveURL(/\/$/)
}

async function shot(page: Page, name: string): Promise<void> {
  mkdirSync(SHOTS, { recursive: true })
  await page.addStyleTag({ content: '#nuxt-devtools-anchor { display: none !important; }' })
  await page.waitForTimeout(500)
  await page.screenshot({ path: join(SHOTS, `${name}.png`) })
}

const row = (page: Page, name: string) => page.locator('.sidebar-projects li', { has: page.getByRole('link', { name, exact: true }) })
/** The open dialog with this title (its content is slotted, so a search inside needs the wa-dialog itself). */
const dialog = (page: Page, name: string) => page.locator(`wa-dialog[open][label="${name}"]`)

/** Nothing in the navigation is wider than it, and only the navigation itself scrolls. */
async function expectOneScrollArea(page: Page): Promise<void> {
  const found = await page.locator('.app-navigation').evaluate((navigation) => {
    const inside = [...navigation.querySelectorAll<HTMLElement>('*')]

    return {
      sideways: navigation.scrollWidth - navigation.clientWidth,
      scrollers: inside.filter(element => ['auto', 'scroll'].includes(getComputedStyle(element).overflowY) && element.scrollHeight > element.clientHeight + 1).length,
      itself: navigation.scrollHeight > navigation.clientHeight
    }
  })
  expect(found).toEqual({ sideways: 0, scrollers: 0, itself: true })
}

async function chooseInMenu(page: Page, scope: ReturnType<Page['locator']>, entry: string): Promise<void> {
  await scope.hover()
  await scope.locator('wa-dropdown wa-button').click()
  await scope.locator('wa-dropdown-item', { hasText: entry }).click()
}

test('forty projects and a long name: one scroll area, nothing sideways, the current project in view', async ({ page }) => {
  const { email, ids } = seed('viele', [LONG, ...Array.from({ length: 39 }, (_, index) => `Projekt ${String(index + 10)}`), 'Weihnachtsessen 2027'])
  await page.setViewportSize({ width: 1280, height: 800 })
  await signIn(page, email)
  await expect(row(page, 'Projekt 10')).toBeVisible()
  await expectOneScrollArea(page)

  // The last one in the alphabet lies below the fold; its page brings it into view.
  await page.goto(`/projects/${ids.at(-1)}`)
  await expect(row(page, 'Weihnachtsessen 2027')).toBeInViewport({ ratio: 0.9 })
  await expectOneScrollArea(page)
  await shot(page, 'de-viele-projekte')

  // A cut name shows in full as a tooltip, a short one does not.
  await page.getByRole('link', { name: LONG }).first().hover()
  await expect(page.locator('.sidebar-projects > wa-tooltip')).toHaveJSProperty('open', true)
  await page.getByRole('link', { name: 'Projekt 10', exact: true }).hover()
  await expect(page.locator('.sidebar-projects > wa-tooltip')).toHaveJSProperty('open', false)
})

test('folders: create with a project, move, undo, manage, delete; no project is lost', async ({ page }) => {
  const names = ['Banderole', 'Gemeinde Oberdorf Dorffest', 'Herbstapéro 2027', 'Praxis Lindenhof', 'Velotour Jura']
  const { email, ids } = seed('ablauf', names, ['Altes Lager'])
  await page.setViewportSize({ width: 1280, height: 900 })
  await signIn(page, email)
  await expect(row(page, 'Banderole')).toBeVisible()
  await shot(page, 'de-ohne-ordner')

  // A new folder, in the dialog of the project.
  await chooseInMenu(page, row(page, 'Praxis Lindenhof'), 'Neuer Ordner')
  const move = dialog(page, 'In Ordner verschieben')
  const name = move.getByRole('textbox', { name: 'Name des Ordners' })
  await expect(name).toBeFocused()
  await move.getByRole('button', { name: 'Anlegen und verschieben' }).click()
  await expect(move.getByText('Gib einen Namen mit mindestens 2 Zeichen ein.')).toBeVisible()
  await name.fill('Kunden')
  await shot(page, 'de-dialog-neuer-ordner')
  await expectAtMostOneDialog(page)
  await move.getByRole('button', { name: 'Anlegen und verschieben' }).click()
  await expect(page.getByText('«Praxis Lindenhof» ist jetzt im Ordner «Kunden».').first()).toBeVisible()
  const folder = page.locator('.folder', { has: page.getByRole('button', { name: /^Kunden/ }) })
  await expect(folder.getByRole('link', { name: 'Praxis Lindenhof' })).toBeFocused()

  // Another project into the same folder, and back again.
  await chooseInMenu(page, row(page, 'Gemeinde Oberdorf Dorffest'), 'In Ordner verschieben')
  await expect(move.getByRole('button', { name: 'Verschieben' })).toHaveCount(0)
  await move.getByRole('radio', { name: 'Kunden' }).click()
  await shot(page, 'de-dialog-verschieben')
  await move.getByRole('button', { name: 'Verschieben' }).click()
  await expect(folder.getByRole('link')).toHaveCount(2)
  await page.getByRole('button', { name: 'Rückgängig' }).last().click()
  await expect(folder.getByRole('link')).toHaveCount(1)

  // «Ordner verwalten»: rename, a new folder first, all saved together.
  await chooseInMenu(page, page.locator('.sidebar-top'), 'Ordner verwalten')
  const manager = dialog(page, 'Ordner verwalten')
  await manager.getByRole('textbox', { name: 'Name des Ordners Kunden' }).fill('Kundschaft')
  await manager.getByRole('button', { name: 'Ordner anlegen' }).click()
  await expect(manager.getByRole('textbox', { name: 'Name des Ordners neuer Ordner' })).toBeFocused()
  await page.keyboard.type('Feste')
  await manager.getByRole('button', { name: 'Feste nach oben' }).click()
  await expect(manager.getByRole('button', { name: 'Feste nach unten' })).toBeFocused()
  await shot(page, 'de-dialog-verwalten')
  await manager.getByRole('button', { name: 'Speichern' }).click()
  await expect(manager).toHaveCount(0)
  await expect(page.locator('.folder-name')).toHaveText(['Feste', 'Kundschaft', 'Archiv'])

  // The archive is there, closed.
  const archive = page.getByRole('button', { name: /^Archiv/ })
  await expect(archive).toHaveAttribute('aria-expanded', 'false')
  await archive.click()
  await expect(page.locator('.sidebar-projects').getByRole('link', { name: 'Altes Lager' })).toBeVisible()
  await archive.click()

  // The page «Projekte» in sections, with the filter.
  await page.goto('/projects')
  await expect(page.locator('main h2')).toHaveText([/Ohne Ordner/, /Feste/, /Kundschaft/])
  await shot(page, 'de-seite-projekte')
  await chooseInMenu(page, page.locator('main li', { hasText: 'Herbstapéro 2027' }), 'In Ordner verschieben')
  await move.getByRole('radio', { name: 'Feste' }).click()
  await move.getByRole('button', { name: 'Verschieben' }).click()
  await expect(page.locator('main section', { hasText: 'Feste' }).getByRole('link', { name: /Herbstapéro/ })).toBeFocused()

  // The filter: one folder alone; a card that is moved away leaves the focus on the filter.
  const filter = page.locator('#projects-filter')
  await filter.click()
  await filter.locator('wa-option', { hasText: 'Kundschaft' }).click()
  await expect(page.locator('main h2')).toHaveText([/Kundschaft/])
  await chooseInMenu(page, page.locator('main li', { hasText: 'Praxis Lindenhof' }), 'In Ordner verschieben')
  await move.getByRole('radio', { name: 'Feste' }).click()
  await move.getByRole('button', { name: 'Verschieben' }).click()
  await expect(page.getByText('Noch keine Projekte. Wähle bei einem Projekt')).toBeVisible()
  await expect(filter).toBeFocused()
  await page.getByRole('button', { name: 'Rückgängig' }).last().click()
  await expect(page.locator('main section').getByRole('link', { name: /Praxis Lindenhof/ })).toBeVisible()
  await filter.click()
  await filter.locator('wa-option', { hasText: 'Alle Ordner' }).click()

  // Mark for deleting: the focus goes to «Behalten».
  await page.locator('main').getByRole('button', { name: 'Ordner verwalten' }).click()
  await manager.getByRole('button', { name: 'Ordner Feste löschen' }).click()
  await expect(manager.getByRole('button', { name: 'Behalten' })).toBeFocused()
  await expect(manager.getByText('Das Projekt darin bleibt, ohne Ordner.')).toBeVisible()
  await shot(page, 'de-dialog-verwalten-loeschen')
  await manager.getByRole('button', { name: 'Abbrechen' }).click()
  await expect(manager).toHaveCount(0)

  // Delete at the folder: the projects stay.
  await chooseInMenu(page, page.locator('.folder-head', { hasText: 'Kundschaft' }), 'Ordner löschen')
  const confirm = dialog(page, 'Ordner «Kundschaft» löschen?')
  await shot(page, 'de-dialog-loeschen')
  await confirm.getByRole('button', { name: 'Ordner löschen' }).click()
  await expect(confirm).toHaveCount(0)
  await expect(page.locator('#sidebar-projects-heading')).toBeFocused()
  await expect(page.locator('.sidebar-projects').getByRole('link')).toHaveCount(names.length)

  // A folder that another window deleted: the dialog says so and offers what is left.
  await chooseInMenu(page, page.locator('.sidebar-top'), 'Ordner verwalten')
  await manager.getByRole('button', { name: 'Ordner anlegen' }).click()
  await page.keyboard.type('Kurzlebig')
  await page.keyboard.press('Enter')
  await expect(manager).toHaveCount(0)
  await chooseInMenu(page, row(page, 'Velotour Jura'), 'In Ordner verschieben')
  artisan('tinker', '--execute=App\\Models\\ProjectFolder::where("name", "Kurzlebig")->delete();')
  await move.getByRole('radio', { name: 'Kurzlebig' }).click()
  await move.getByRole('button', { name: 'Verschieben' }).click()
  await expect(move.getByText('Diesen Ordner gibt es nicht mehr.')).toBeVisible()
  await expect(move.getByRole('radio', { name: 'Kurzlebig' })).toHaveCount(0)
  await page.keyboard.press('Escape')

  // The page of a project opens its closed folder.
  await page.getByRole('button', { name: /^Feste/ }).click()
  await page.goto(`/projects/${ids[2]}`)
  await expect(row(page, 'Herbstapéro 2027')).toBeVisible()

  // Deleted in the manager that was opened at the folder: its menu is gone, the heading takes the focus.
  await chooseInMenu(page, page.locator('.folder-head', { hasText: 'Feste' }), 'Ordner bearbeiten')
  await expect(manager.getByRole('textbox', { name: 'Name des Ordners Feste' })).toBeFocused()
  await manager.getByRole('button', { name: 'Ordner Feste löschen' }).click()
  await manager.getByRole('button', { name: 'Speichern' }).click()
  await expect(manager).toHaveCount(0)
  await expect(page.locator('#sidebar-projects-heading')).toBeFocused()
  await expect(page.locator('.sidebar-projects').getByRole('link')).toHaveCount(names.length)
})

test('folders in light and dark, English, narrow and Zen', async ({ page, context, baseURL }) => {
  const { email, ids } = seed('bilder', ['Banderole', 'Club DB', 'Glyph Atelier', 'Gemeinde Oberdorf Dorffest', 'Herbstapéro 2027', LONG, 'Praxis Lindenhof', 'Velotour Jura', 'Weihnachtsessen 2027', 'Weiterbildung'], ['Altes Lager'])
  artisan('tinker', `--execute=${[
    `$u = App\\Models\\User::where("email", "${email}")->first(); $s = app(App\\Services\\ProjectFolders::class); $ids = [${ids.join(',')}];`,
    `$put = function ($name, $icon, $at) use ($u, $s, $ids) { $f = $s->create($u, $name, $icon, null); foreach ($at as $i) { $s->assign($u, App\\Models\\Project::find($ids[$i]), $f->id); } };`,
    `$put("Kunden", "briefcase", [3, 5, 6]); $put("Mollo Apps", null, [0, 1, 2]); $put("Feste und Anlässe", "champagne-glasses", [4, 8]); $put("Später", null, []);`
  ].join(' ')}`)
  await page.setViewportSize({ width: 1280, height: 1100 })
  await signIn(page, email)

  for (const scheme of ['light', 'dark'] as const) {
    await page.evaluate(mode => localStorage.setItem('color-mode', mode), scheme)
    await page.goto(`/projects/${ids[8]}`)
    await expect(row(page, 'Weihnachtsessen 2027')).toBeVisible()
    await shot(page, `de-${scheme === 'light' ? 'hell' : 'dunkel'}-leiste`)
    await page.goto('/projects')
    await expect(page.locator('main h2').first()).toBeVisible()
    await shot(page, `de-${scheme === 'light' ? 'hell' : 'dunkel'}-seite`)
  }
  await page.evaluate(() => localStorage.setItem('color-mode', 'light'))

  await page.setViewportSize({ width: 390, height: 844 })
  // The current project is in view when the navigation opens (addendum of 18.12., iPad).
  await page.goto(`/projects/${ids[8]}`)
  await expect(page.getByRole('heading', { name: 'Weihnachtsessen 2027' })).toBeVisible()
  await page.locator('wa-page').evaluate(element => (element as HTMLElement & { showNavigation: () => void }).showNavigation())
  await expect(row(page, 'Weihnachtsessen 2027')).toBeInViewport({ ratio: 0.9 })
  await page.goto('/projects')
  await expect(page.locator('main h2').first()).toBeVisible()
  expect(await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth)).toBe(0)
  await shot(page, 'de-schmal-390-seite')
  await page.locator('wa-page').evaluate(element => (element as HTMLElement & { showNavigation: () => void }).showNavigation())
  await expect(row(page, 'Velotour Jura')).toBeVisible()
  await shot(page, 'de-schmal-390-leiste')
  // The drawer closes before the dialog opens (R11).
  await row(page, 'Velotour Jura').locator('wa-dropdown wa-button').click()
  await row(page, 'Velotour Jura').locator('wa-dropdown-item').first().click()
  await expect(dialog(page, 'In Ordner verschieben')).toHaveCount(1)
  await expect(page.locator('wa-page')).toHaveJSProperty('navOpen', false)
  await shot(page, 'de-schmal-390-dialog')
  await page.keyboard.press('Escape')
  await expect(dialog(page, 'In Ordner verschieben')).toHaveCount(0)

  await page.setViewportSize({ width: 1280, height: 1100 })
  await context.addCookies([{ name: 'locale', value: 'en', url: baseURL! }])
  await page.goto('/projects')
  await expect(page.getByRole('heading', { name: 'Without a folder' })).toBeVisible()
  await shot(page, 'en-seite')
  await chooseInMenu(page, row(page, 'Velotour Jura'), 'Move to folder')
  await expect(dialog(page, 'Move to folder')).toHaveCount(1)
  await shot(page, 'en-dialog-verschieben')
  await page.keyboard.press('Escape')

  await page.getByRole('button', { name: /Zen/ }).first().click()
  await expect(page.locator('.app-navigation')).toBeHidden()
  await shot(page, 'en-zen-seite')
})
