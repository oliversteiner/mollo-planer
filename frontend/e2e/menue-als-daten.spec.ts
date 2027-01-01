import { mkdirSync, writeFileSync } from 'node:fs'
import { join } from 'node:path'
import type { Locator, Page } from '@playwright/test'
import { expect, test } from '@playwright/test'
import { artisan, enterCode, freshTotp, login, PASSWORD, resetThrottles } from './support/helpers'

/**
 * The menu is data (Auftrag 154 B): what each role sees in the sidebar and in the user menu. The snapshots were made
 * before the layout was rebuilt; an entry, an order, a link or a name that changes shows here.
 *
 * With SCREENSHOTS_DIR the same states are photographed (sidebar closed and open, user menu; wide, tablet, phone; light
 * and dark), to compare two states of the code pixel by pixel on the same machine. The content next to the menu is
 * hidden: it holds a build number and times.
 */
const SCREENSHOT_DIR = process.env.SCREENSHOTS_DIR

interface Account {
  key: string
  name: string
  role: 'ADMIN' | 'MITGLIED'
  /** Every account its own: a code is good for one login in 30 seconds. */
  secret: string
  projects: number
  /** One deleted project and two open proposals: the trash and the pill at «Ideen». */
  full: boolean
  agent: boolean
}

const accounts: Account[] = [
  { key: 'admin', name: 'Vera Verwalterin', role: 'ADMIN', secret: 'KRSXG5CTMVRXEZLU', projects: 2, full: false, agent: false },
  { key: 'member', name: 'Milo Mitglied', role: 'MITGLIED', secret: 'MFRGGZDFMZTWQ2LK', projects: 1, full: false, agent: false },
  { key: 'member-full', name: 'Milena Mitglied', role: 'MITGLIED', secret: 'NB2W45DFOIZA4DTP', projects: 30, full: true, agent: false },
  // No browser session belongs to an agent; the menu follows its rights all the same (never billing, never agents).
  { key: 'agent', name: 'Alma Agent', role: 'ADMIN', secret: 'ONSWG4TFOQZDGNBV', projects: 2, full: false, agent: true }
]

function seed(account: Account): string {
  const email = `menu-${account.key}@e2e.test`

  artisan('tinker', `--execute=${[
    `$u = App\\Models\\User::firstOrNew(["email" => "${email}"]);`,
    `$new = ! $u->exists; $u->name = "${account.name}"; $u->password = "${PASSWORD}"; $u->role = App\\Enums\\UserRole::${account.role};`,
    `$u->forceFill(["is_agent" => false, "locale" => "de", "email_verified_at" => now(), "approved_at" => now(), "two_factor_confirmed_at" => now(), "two_factor_secret" => Laravel\\Fortify\\Fortify::currentEncrypter()->encrypt("${account.secret}"), "two_factor_recovery_codes" => Laravel\\Fortify\\Fortify::currentEncrypter()->encrypt(json_encode(["${account.key}-recovery"]))])->save();`,
    'if ($new) {',
    `  foreach (range(1, ${account.projects}) as $n) { App\\Models\\Project::factory()->withMember($u, App\\Enums\\ProjectRole::OWNER)->create(["name" => sprintf("Menü ${account.key} %02d", $n), "icon" => $n % 3 ? "folder" : "globe"]); }`,
    ...(account.full
      ? [
          '  App\\Models\\Project::factory()->withMember($u, App\\Enums\\ProjectRole::OWNER)->create(["name" => "Menü gelöscht"])->delete();',
          '  App\\Models\\Idea::factory()->count(2)->create(["user_id" => App\\Models\\User::where("email", "admin@e2e.test")->first()->id, "addressed_to_user_id" => $u->id, "kind" => App\\Enums\\IdeaKind::PROJECT]);'
        ]
      : []),
    '} echo "ok";'
  ].join(' ')}`)

  return email
}

/** The rights an agent with this role has: asked of the backend, not written down here. */
function agentRights(email: string): string[] {
  const out = artisan('tinker', `--execute=$u = App\\Models\\User::where("email", "${email}")->first(); $u->is_agent = true; echo "RIGHTS".json_encode(array_map(fn ($right) => $right->name, App\\Support\\Rights::rightsOf($u)));`)

  return JSON.parse(out.split('RIGHTS')[1]!.trim()) as string[]
}

async function openMenu(page: Page, account: Account): Promise<void> {
  const email = seed(account)

  if (account.agent) {
    const rights = agentRights(email)
    await page.route('**/api', async (route) => {
      if ((route.request().postDataJSON() as { operationName?: string } | null)?.operationName !== 'Viewer') {
        return route.fallback()
      }

      const response = await route.fetch()
      const body = await response.json() as { data?: { viewerRights?: string[] } }

      if (body.data?.viewerRights) {
        body.data.viewerRights = rights
      }

      await route.fulfill({ response, json: body })
    })
  }

  resetThrottles()
  await login(page, email)
  await expect(page.getByRole('heading', { name: 'Zweiter Faktor' })).toBeVisible()
  await enterCode(page, await freshTotp(account.secret))
  await expect(page).toHaveURL(/\/$/)
  await page.goto('/system/version')
  await expect(page.getByRole('navigation', { name: 'Hauptnavigation' })).toBeVisible()
  await page.waitForLoadState('networkidle')
}

/** Folded sections: only what is there for the role. */
async function setSections(page: Page, open: boolean): Promise<void> {
  await page.locator('.app-navigation wa-details').evaluateAll((all, value) => all.forEach((details) => {
    (details as HTMLElement & { open: boolean }).open = value
  }), open)
}

/** Photographs until two pictures in a row are the same: icons, fonts and drawers have arrived. */
async function photograph(page: Page, name: string): Promise<void> {
  let last = Buffer.alloc(0)

  for (let attempt = 0; attempt < 20; attempt++) {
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

const userMenu = (page: Page): Locator => page.locator('wa-dropdown:has(> .user-menu-button)')

async function photographAll(page: Page, account: Account): Promise<void> {
  mkdirSync(SCREENSHOT_DIR!, { recursive: true })

  for (const scheme of ['light', 'dark'] as const) {
    await page.emulateMedia({ colorScheme: scheme })

    for (const width of [1280, 768, 375]) {
      await page.setViewportSize({ width, height: 900 })
      await page.goto('/system/version')
      await page.waitForLoadState('networkidle')
      await page.addStyleTag({ content: '#main-content { visibility: hidden !important }' })

      if (width < 1024) {
        await page.locator('wa-page [part~="navigation-toggle"]').first().click()
      }

      await expect(page.getByRole('navigation', { name: 'Hauptnavigation' })).toBeVisible()
      await page.mouse.move(width - 5, 880)
      const name = `${account.key}-${width}-${scheme}`
      await photograph(page, `${name}-closed`)
      await setSections(page, true)
      await photograph(page, `${name}-open`)
      await page.locator('.app-navigation').evaluate(element => element.scrollTo(0, element.scrollHeight))
      await photograph(page, `${name}-open-end`)
      await setSections(page, false)
      await page.locator('.user-menu-button').click()
      await expect(userMenu(page).getByText('Abmelden')).toBeVisible()
      await photograph(page, `${name}-user-menu`)
    }
  }
}

for (const account of accounts) {
  test(`the menu of ${account.key}: entries, order, links, user menu`, async ({ page }) => {
    test.setTimeout(SCREENSHOT_DIR ? 240_000 : 90_000)
    await openMenu(page, account)

    if (account.projects > 0 && account.role === 'MITGLIED') {
      await expect(page.getByRole('region', { name: 'Projekte' }).getByRole('link')).toHaveText(Array.from({ length: account.projects }, (_, n) => `Menü ${account.key} ${String(n + 1).padStart(2, '0')}`))
    }

    await setSections(page, true)
    const parts: [string, Locator][] = [
      ['main', page.getByRole('navigation', { name: 'Hauptnavigation' })],
      ['billing', page.getByRole('navigation', { name: 'Abrechnung' })],
      ['administration', page.getByRole('navigation', { name: 'Administration' })]
    ]

    for (const [part, locator] of parts) {
      if (part === 'billing' && (account.role !== 'ADMIN' || account.agent)) {
        await expect(locator).toHaveCount(0)
        continue
      }

      await expect(locator).toMatchAriaSnapshot({ name: `${account.key}-${part}.aria.yml` })
    }

    await page.locator('.user-menu-button').click()
    await expect(userMenu(page).getByText('Abmelden')).toBeVisible()
    await expect(userMenu(page)).toMatchAriaSnapshot({ name: `${account.key}-user-menu.aria.yml` })

    if (SCREENSHOT_DIR) {
      mkdirSync(SCREENSHOT_DIR, { recursive: true })

      for (const [part, locator] of [...parts, ['user-menu', userMenu(page)] as [string, Locator]]) {
        if (await locator.count() > 0) {
          writeFileSync(join(SCREENSHOT_DIR, `${account.key}-${part}.aria.yml`), `${await locator.ariaSnapshot()}\n`)
        }
      }

      await page.keyboard.press('Escape')
      await photographAll(page, account)
    }
  })
}
