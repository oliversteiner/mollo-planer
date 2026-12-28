import { mkdirSync, readFileSync, writeFileSync } from 'node:fs'
import { join } from 'node:path'
import type { Page } from '@playwright/test'
import { expect, test } from '@playwright/test'
import { artisan, enterCode, freshTotp, login, PASSWORD, resetThrottles } from './support/helpers'

/**
 * The main pages in German and English (Auftrag 132 A): every page opens, says its language and shows no raw key in
 * place of a text.
 *
 * With SCREENSHOTS_DIR the pages are photographed (light and dark), to compare two states of the code pixel by pixel on
 * the same machine. Dates, the clock of the browser and the build are fixed for that.
 */
const SCREENSHOT_DIR = process.env.SCREENSHOTS_DIR
const ID = 91000

const languages = [
  { code: 'de', html: 'de-CH', secret: 'KRSXG5CTMVRXEZL5' },
  { code: 'en', html: 'en-GB', secret: 'MFRGGZDFMZTWQ2L6' }
] as const

type Language = typeof languages[number]

/** One project per language with fixed ids, so the two tests do not depend on each other. */
const projectId = (language: Language): number => ID + languages.indexOf(language)

const paths = (id: number): Record<string, string> => ({
  'dashboard': '/',
  'my-tasks': '/my-tasks',
  'ideas': '/ideas',
  'assistant': '/assistant',
  'projects': '/projects',
  'project': `/projects/${id}`,
  'kanban': `/projects/${id}/kanban`,
  'members': `/projects/${id}/members`,
  'statistics': `/projects/${id}/statistics`,
  'documents': `/projects/${id}/documents`,
  'project-settings': `/projects/${id}/settings`,
  'trash': '/trash',
  'templates': '/templates',
  'profile': '/profile',
  'help': '/help',
  'version': '/system/version',
  'rights': '/system/rechte',
  'roles': '/admin/roles',
  'agents': '/admin/agents',
  'settings': '/admin/settings',
  'invoices': '/billing/invoices',
  'customers': '/billing/customers',
  'billing-settings': '/billing/settings'
})

function keysOf(value: object, prefix = ''): string[] {
  return Object.entries(value).flatMap(([key, entry]) => typeof entry === 'object' && entry !== null
    ? keysOf(entry, `${prefix}${key}.`)
    : [`${prefix}${key}`])
}

const keys = new Set([
  ...keysOf(JSON.parse(readFileSync('i18n/locales/en.json', 'utf8')) as object),
  ...keysOf(JSON.parse(readFileSync('layers/addressbook/i18n/locales/en.json', 'utf8')) as object)
].filter(key => key.includes('.')))

function seed(language: Language): string {
  const email = `language-${language.code}@e2e.test`
  const id = projectId(language)

  artisan('tinker', `--execute=${[
    'Illuminate\\Support\\Carbon::setTestNow("2026-11-02 09:00:00");',
    `$u = App\\Models\\User::firstOrNew(["email" => "${email}"]);`,
    `$new = ! $u->exists; $u->name = "Lena Sprache"; $u->password = "${PASSWORD}"; $u->role = App\\Enums\\UserRole::ADMIN;`,
    `$u->forceFill(["locale" => "${language.code}", "email_verified_at" => now(), "approved_at" => now(), "two_factor_confirmed_at" => now(), "two_factor_secret" => Laravel\\Fortify\\Fortify::currentEncrypter()->encrypt("${language.secret}"), "two_factor_recovery_codes" => Laravel\\Fortify\\Fortify::currentEncrypter()->encrypt(json_encode(["${language.code}-recovery"]))])->save();`,
    'if ($new) {',
    `  $p = App\\Models\\Project::factory()->withMember($u, App\\Enums\\ProjectRole::OWNER)->create(["id" => ${id}, "name" => "Atlas", "icon" => "globe", "description" => null]);`,
    `  $m = App\\Models\\Milestone::factory()->for($p)->create(["id" => ${id}, "title" => "Atlas 1.0", "description" => null, "due_date" => "2027-03-04"]);`,
    `  $t = App\\Models\\Todo::factory()->for($m)->create(["id" => ${id}, "title" => "Karten", "description" => null, "due_date" => "2027-02-03"]);`,
    `  foreach (["PLANNED", "IN_PROGRESS", "REVIEW", "DONE"] as $n => $s) { App\\Models\\Task::factory()->for($t)->create(["id" => ${id * 10} + $n, "title" => "Blatt ".($n + 1), "description" => null, "due_date" => "2027-01-0".($n + 2), "status" => constant("App\\\\Enums\\\\TaskStatus::".$s), "assigned_user_id" => $u->id, "created_by" => $u->id]); }`,
    '}',
    'echo "ok";'
  ].join(' ')}`)

  return email
}

async function open(page: Page, path: string): Promise<void> {
  await page.goto(path)
  // Data and icons have arrived; the limit is for a page whose network never gets quiet.
  await page.waitForLoadState('networkidle', { timeout: 10_000 }).catch(() => undefined)
  await expect(page.locator('#main-content')).toBeVisible()
}

/** Photographs until two pictures in a row are the same: icons, fonts and data have arrived. */
async function photograph(page: Page, name: string): Promise<void> {
  let last = Buffer.alloc(0)

  for (let attempt = 0; attempt < 30; attempt++) {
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

for (const language of languages) {
  test.describe(`the main pages in ${language.code}`, () => {
    // One login for all pages; the two languages may run at the same time (--fully-parallel --workers=2).
    test.describe.configure({ mode: 'default' })
    let page: Page

    test.beforeAll(async ({ browser }) => {
      test.setTimeout(180_000)
      page = await browser.newPage({ viewport: { width: 1280, height: 800 } })
      await page.route('**/build.json', route => route.fulfill({
        json: { version: '1.1', build: '1', sha: 'a'.repeat(40), shortSha: 'aaaaaaa', builtAt: '2026-11-02T08:00:00.000Z', ref: null, environment: 'local' }
      }))
      const email = seed(language)

      resetThrottles()
      await login(page, email)
      await expect(page.getByRole('heading', { name: 'Zweiter Faktor' })).toBeVisible()
      await enterCode(page, await freshTotp(language.secret))
      await expect(page).toHaveURL(/\/$/)
      await page.context().addCookies([{ name: 'locale', value: language.code, url: page.url() }])
      await page.clock.setFixedTime(new Date('2026-12-01T09:00:00+01:00'))
    })

    test.afterAll(async () => {
      await page.close()
    })

    for (const [name, path] of Object.entries(paths(projectId(language)))) {
      test(`${name}: language of the page, no raw keys`, async () => {
        // The API counts requests per minute and account.
        resetThrottles()
        await open(page, path)
        await expect(page.locator('html')).toHaveAttribute('lang', language.html)
        const words = (await page.locator('body').innerText()).split(/\s+/)
        expect(words.filter(word => keys.has(word)), `raw keys on ${path}`).toEqual([])

        if (SCREENSHOT_DIR) {
          mkdirSync(SCREENSHOT_DIR, { recursive: true })

          for (const scheme of ['light', 'dark'] as const) {
            await page.emulateMedia({ colorScheme: scheme })
            await photograph(page, `${language.code}-${name}-${scheme}`)
          }
        }
      })
    }
  })
}

/** Before the person chose a language (no cookie, no account) the browser decides, and English when it asks for none of ours (Auftrag 165). */
for (const { browser, html, heading } of [
  { browser: 'es', html: 'en-GB', heading: 'Sign in' },
  { browser: 'es-ES', html: 'en-GB', heading: 'Sign in' },
  { browser: 'en-US', html: 'en-GB', heading: 'Sign in' },
  { browser: 'de-CH', html: 'de-CH', heading: 'Anmelden' }
]) {
  test.describe(`a browser in ${browser}`, () => {
    test.use({ locale: browser })

    test(`shows the sign-in in ${html}`, async ({ page }) => {
      await page.goto('/login')
      await expect(page.locator('html')).toHaveAttribute('lang', html)
      await expect(page.getByRole('heading', { name: heading, exact: true })).toBeVisible()
    })
  })
}
