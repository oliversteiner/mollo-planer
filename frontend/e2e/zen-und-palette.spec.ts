import { mkdirSync, writeFileSync } from 'node:fs'
import { join } from 'node:path'
import type { Locator, Page } from '@playwright/test'
import { expect, test } from '@playwright/test'
import { artisan, enterCode, freshTotp, login, PASSWORD, resetThrottles } from './support/helpers'

/**
 * The search (command palette) and the Zen view (Auftrag 155): made before both moved to the layer of the kit, so what
 * people do with them is held by a browser test. Entries follow the rights, Zen hides what belongs to the frame and gives
 * it back, the mood and the view stay after a reload.
 *
 * With SCREENSHOTS_DIR the same states are photographed (wide, tablet, phone; light and dark), to compare two states of
 * the code pixel by pixel on the same machine.
 */
const SCREENSHOT_DIR = process.env.SCREENSHOTS_DIR

interface Account {
  key: string
  name: string
  role: 'ADMIN' | 'MITGLIED'
  secret: string
  /** The project, milestone, todo and tasks get fixed ids from here: the pictures show them. */
  id: number
}

interface Work {
  project: string
  todo: string
  task: string
}

/** Every test has its own person: a code is good for one login in 30 seconds, and the tests may run side by side. */
const people = {
  adminSearch: { key: 'admin-search', name: 'Zora Verwalterin', role: 'ADMIN', secret: 'KRSXG5CTMVRXEZL2', id: 90100 },
  memberSearch: { key: 'member-search', name: 'Zeno Mitglied', role: 'MITGLIED', secret: 'MFRGGZDFMZTWQ2L3', id: 90200 },
  view: { key: 'view', name: 'Zita Ansicht', role: 'MITGLIED', secret: 'NB2W45DFOIZA4DT4', id: 90300 },
  focus: { key: 'focus', name: 'Zoe Fokus', role: 'ADMIN', secret: 'ONSWG4TFOQZDGNB5', id: 90400 },
  admin: { key: 'admin', name: 'Zora Verwalterin', role: 'ADMIN', secret: 'GEZDGNBVGY3TQOJQ', id: 90500 },
  member: { key: 'member', name: 'Zeno Mitglied', role: 'MITGLIED', secret: 'MZXW6YTBOI2DKNRT', id: 90600 }
} satisfies Record<string, Account>

/** The entries of the search by role: pages and general actions, in order (the projects follow). */
const pages = {
  admin: ['page-dashboard', 'page-my-tasks', 'page-assistant', 'page-ideas', 'page-projects', 'page-trash', 'page-profile', 'page-help', 'page-templates', 'page-database', 'page-status', 'page-version', 'page-users', 'page-agents', 'page-roles', 'page-settings'],
  member: ['page-dashboard', 'page-my-tasks', 'page-assistant', 'page-ideas', 'page-projects', 'page-trash', 'page-profile', 'page-help', 'page-templates', 'page-status', 'page-version']
}
const actions = {
  admin: ['zen-start', 'mood', 'logout', 'projects-create', 'my-tasks-ideas'],
  member: ['zen-start', 'mood', 'logout', 'my-tasks-ideas']
}

/** One person with a project of fixed texts and dates, so two runs show the same. */
function seed(account: Account): Work & { email: string } {
  const email = `zen-${account.key}@e2e.test`
  artisan('tinker', `--execute=${[
    `$u = App\\Models\\User::firstOrNew(["email" => "${email}"]);`,
    `$new = ! $u->exists; $u->name = "${account.name}"; $u->password = "${PASSWORD}"; $u->role = App\\Enums\\UserRole::${account.role};`,
    `$u->forceFill(["locale" => "de", "email_verified_at" => now(), "approved_at" => now(), "two_factor_confirmed_at" => now(), "two_factor_secret" => Laravel\\Fortify\\Fortify::currentEncrypter()->encrypt("${account.secret}"), "two_factor_recovery_codes" => Laravel\\Fortify\\Fortify::currentEncrypter()->encrypt(json_encode(["${account.key}-recovery"]))])->save();`,
    'if ($new) {',
    '  Illuminate\\Support\\Carbon::setTestNow("2026-11-02 09:00:00");',
    `  $p = App\\Models\\Project::factory()->withMember($u, App\\Enums\\ProjectRole::OWNER)->create(["id" => ${account.id}, "name" => "Zen ${account.key}", "icon" => "leaf", "description" => null]);`,
    `  $m = App\\Models\\Milestone::factory()->for($p)->create(["id" => ${account.id}, "title" => "Ruhe finden", "description" => null, "due_date" => null]);`,
    `  $t = App\\Models\\Todo::factory()->for($m)->create(["id" => ${account.id}, "title" => "Kies rechen", "description" => null, "due_date" => null]);`,
    `  foreach (["PLANNED", "IN_PROGRESS", "DONE"] as $n => $s) { App\\Models\\Task::factory()->for($t)->create(["id" => ${account.id} + $n, "title" => "Stein ".($n + 1), "description" => null, "due_date" => null, "status" => constant("App\\\\Enums\\\\TaskStatus::".$s), "assigned_user_id" => $u->id, "created_by" => $u->id]); }`,
    '}',
    'echo "ok";'
  ].join(' ')}`)

  return { email, project: String(account.id), todo: String(account.id), task: String(account.id) }
}

/** Questions to the API without an answer, per page. */
const openQueries = new Map<Page, number>()

function countQueries(page: Page): void {
  const change = (by: number) => (request: { url: () => string, method: () => string }) => {
    if (request.method() === 'POST' && request.url().endsWith('/graphql')) {
      openQueries.set(page, (openQueries.get(page) ?? 0) + by)
    }
  }

  page.on('request', change(1))
  page.on('requestfinished', change(-1))
  page.on('requestfailed', change(-1))
}

async function signIn(page: Page, account: Account): Promise<Work> {
  const { email, ...work } = seed(account)

  countQueries(page)

  resetThrottles()
  await login(page, email)
  await expect(page.getByRole('heading', { name: 'Zweiter Faktor' })).toBeVisible()
  await enterCode(page, await freshTotp(account.secret))
  await expect(page).toHaveURL(/\/$/)

  return work
}

const searchField = (page: Page): Locator => page.locator('#command-search').locator('input')

async function openPalette(page: Page): Promise<void> {
  await page.keyboard.press('ControlOrMeta+k')
  await expect(page.locator('wa-dialog[open] #command-list')).toBeVisible()
  await expect(searchField(page)).toBeFocused()
}

async function closePalette(page: Page): Promise<void> {
  await page.keyboard.press('Escape')
  await expect(page.locator('wa-dialog[open]')).toHaveCount(0)
}

async function entryIds(page: Page): Promise<string[]> {
  return await page.locator('#command-list [role="option"]').evaluateAll(all => all.map(entry => entry.id.replace(/^command-/, '')))
}

/** The value of a cookie as the app wrote it: encoded, and a text of digits in quotes. */
async function cookie(page: Page, name: string): Promise<string | undefined> {
  const value = (await page.context().cookies()).find(entry => entry.name === name)?.value

  return value === undefined ? undefined : decodeURIComponent(value).replaceAll('"', '')
}

/** Photographs until two pictures in a row are the same: icons, fonts and drawers have arrived. */
async function photograph(page: Page, name: string): Promise<void> {
  let last = Buffer.alloc(0)

  for (let attempt = 0; attempt < 25; attempt++) {
    const picture = await page.screenshot({ animations: 'disabled', caret: 'hide' })

    if (picture.equals(last)) {
      writeFileSync(join(SCREENSHOT_DIR!, `${name}.png`), picture)

      return
    }

    last = picture
    await page.waitForTimeout(150)
  }

  throw new Error(`${name} does not come to rest`)
}

/** Waits until the page is built and no question to the API has been open for 400 ms («networkidle» never comes here). */
async function settled(page: Page): Promise<void> {
  await expect(page.locator('main')).toBeVisible()
  let quiet = 0

  await expect.poll(() => {
    quiet = (openQueries.get(page) ?? 0) === 0 ? quiet + 1 : 0

    return quiet
  }, { intervals: [100], timeout: 20_000 }).toBeGreaterThan(4)
}

async function open(page: Page, url: string): Promise<void> {
  await page.goto(url)
  await settled(page)
}

async function setView(page: Page, view: 'full' | 'calm'): Promise<void> {
  await page.context().addCookies([{ name: 'view_mode', value: view, url: new URL(page.url()).origin }])
}

async function photographAll(page: Page, account: Account, work: Work): Promise<void> {
  mkdirSync(SCREENSHOT_DIR!, { recursive: true })
  await page.clock.setFixedTime(new Date('2026-11-05T09:00:00'))

  for (const scheme of ['light', 'dark'] as const) {
    await page.emulateMedia({ colorScheme: scheme })

    for (const width of [1280, 768, 375]) {
      // Three pages of questions per width: more than the API allows in a minute, and its toast would be in the picture.
      resetThrottles()
      await page.setViewportSize({ width, height: 900 })
      const shot = (name: string) => photograph(page, `${account.key}-${width}-${scheme}-${name}`)

      await setView(page, 'full')
      await open(page, '/my-tasks')
      await openPalette(page)
      await shot('palette-empty')
      await searchField(page).fill('benutzer')
      await shot('palette-word')
      await searchField(page).fill('zen')
      await shot('palette-zen')
      await searchField(page).fill(`k-${work.task}`)
      await expect(page.locator(`[id="command-hit-k-${work.task}"]`)).toBeVisible()
      await shot('palette-reference')
      await closePalette(page)

      await setView(page, 'calm')
      await open(page, '/my-tasks')
      await shot('zen-my-tasks')
      await openPalette(page)
      await shot('zen-palette')
      await searchField(page).fill('stimmung')
      await page.keyboard.press('Enter')
      await expect(page.locator('wa-drawer[open] #mood-brightness')).toBeVisible()
      await page.waitForTimeout(400)
      await shot('zen-mood')
      await page.keyboard.press('Escape')

      await open(page, `/projects/${work.project}/kanban`)
      await expect(page.getByText('Stein 2')).toBeVisible()
      await shot('zen-kanban')
      await open(page, `/projects/${work.project}/kanban?task=${work.task}&focus=1`)
      await expect(page.getByText('Keine Kommentare', { exact: true })).toBeVisible()
      await shot('focus-task')
      await open(page, `/projects/${work.project}?todo=${work.todo}&focus=1`)
      await expect(page.getByText('Stein 3').filter({ visible: true }).first()).toBeVisible()
      await shot('focus-todo')
    }
  }
}

for (const account of [people.adminSearch, people.memberSearch]) {
  test(`${account.key}: the search has the entries of the role and works with the keyboard`, async ({ page }) => {
    await signIn(page, account)
    await open(page, '/my-tasks')
    await openPalette(page)

    const ids = (await entryIds(page)).filter(id => !id.startsWith('project-'))
    expect(ids.filter(id => id.startsWith('page-'))).toEqual(pages[account.role === 'ADMIN' ? 'admin' : 'member'])
    expect(ids.filter(id => !id.startsWith('page-')).sort()).toEqual([...actions[account.role === 'ADMIN' ? 'admin' : 'member']].sort())
    await expect(page.locator('#command-list').getByRole('option', { name: `Zen ${account.key}` })).toHaveCount(1)

    // «Benutzer» is there only with its right.
    await searchField(page).fill('benutzer')
    await expect(page.locator('#command-page-users')).toHaveCount(account.role === 'ADMIN' ? 1 : 0)

    // Arrow and Enter: the page opens, the search closes.
    await searchField(page).fill('hilfe')
    await expect(page.locator('#command-page-help')).toHaveAttribute('aria-selected', 'true')
    await page.keyboard.press('Enter')
    await expect(page).toHaveURL(/\/help/)
    await expect(page.locator('wa-dialog[open]')).toHaveCount(0)
  })
}

test('Zen hides the frame and gives it back; the mood and the view stay', async ({ page }) => {
  const work = await signIn(page, people.view)
  await open(page, `/projects/${work.project}/kanban`)
  const frame = page.locator('[data-zen="hide"]')
  const total = await frame.count()
  expect(total).toBeGreaterThan(3)
  await expect(page.locator('.zen-shell')).toBeHidden()

  await page.getByRole('button', { name: 'Zen' }).first().click()
  await expect(page.locator('html')).toHaveAttribute('data-view', 'calm')
  await expect(page.locator('.zen-shell')).toBeVisible()
  await expect(page.locator('.zen-project')).toHaveText('Zen view')
  await expect(page.locator('[data-zen="hide"]:visible')).toHaveCount(0)
  expect(await cookie(page, 'view_mode')).toBe('calm')
  expect(await cookie(page, 'zen_area')).toBe(`/projects/${work.project}/kanban`)

  // The mood: chosen in the drawer, kept for a year in two cookies.
  await openPalette(page)
  await searchField(page).fill('stimmung')
  await page.keyboard.press('Enter')
  const drawer = page.locator('wa-drawer[open]')
  await expect(drawer.locator('#mood-brightness')).toBeVisible()
  await drawer.getByRole('button', { name: 'Leder' }).click()
  await expect.poll(() => cookie(page, 'zen_brightness')).toBe('88')
  expect(await cookie(page, 'zen_contrast')).toBe('55')
  const ground = await page.locator('html').evaluate(element => element.style.getPropertyValue('--zen-bg'))
  expect(ground).not.toBe('')

  await page.reload()
  await settled(page)
  await expect(page.locator('html')).toHaveAttribute('data-view', 'calm')
  expect(await page.locator('html').evaluate(element => element.style.getPropertyValue('--zen-bg'))).toBe(ground)

  // Outside a work area Zen offers the area last visited; the help itself stays.
  await openPalette(page)
  await expect(page.locator('.command-zen-row [role="option"]')).toHaveText(['Zen-Ansicht verlassen', 'Stimmung'])
  await page.keyboard.press('Enter')
  await expect(page.locator('html')).toHaveAttribute('data-view', 'full')
  await expect(page.locator('.zen-shell')).toBeHidden()
  await expect(page.locator('.app-navigation')).toBeVisible()
  expect(await page.locator('html').evaluate(element => element.style.getPropertyValue('--zen-bg'))).toBe('')

  await open(page, '/profile')
  await openPalette(page)
  await expect(page.locator('#command-zen-start')).toContainText('Zen view, Tasks')
  await closePalette(page)
})

test('Focus shows one task alone, Escape leads back', async ({ page }) => {
  const work = await signIn(page, people.focus)
  await open(page, `/projects/${work.project}/kanban?task=${work.task}&focus=1`)
  await expect(page.locator('html')).toHaveAttribute('data-view', 'focus')
  await expect(page.locator('.zen-project')).toHaveText('Zen focus')
  await expect(page.locator('[data-zen="hide"]:visible')).toHaveCount(0)
  await page.locator('body').press('Escape')
  await expect(page.locator('html')).toHaveAttribute('data-view', 'full')
  await expect(page).not.toHaveURL(/focus=1/)
})

for (const account of [people.admin, people.member]) {
  test(`pictures of ${account.key}`, async ({ page }) => {
    test.skip(!SCREENSHOT_DIR, 'only with SCREENSHOTS_DIR')
    test.setTimeout(400_000)
    const work = await signIn(page, account)
    await photographAll(page, account, work)
  })
}
