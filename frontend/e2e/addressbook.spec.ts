import { mkdirSync, writeFileSync } from 'node:fs'
import { join } from 'node:path'
import type { Page } from '@playwright/test'
import { expect, test } from '@playwright/test'
import { artisan, enterCode, expectAtMostOneDialog, freshTotp, login, PASSWORD, resetThrottles, unexpected, watch } from './support/helpers'

/**
 * The customers of the billing are contacts of the address book (layers/addressbook, Auftrag 135 B). With SCREENSHOTS_DIR
 * the pages of the customers and the form of an invoice are photographed in both languages, light and dark, to compare
 * two states of the code pixel by pixel on the same machine.
 */
const SCREENSHOT_DIR = process.env.SCREENSHOTS_DIR

/** Every account its own: a code is good for one login in 30 seconds. */
const accounts = [
  { locale: 'de', secret: 'GEZDGNBVGY3TQOJQ', words: { create: 'Kunde anlegen', actions: 'Aktionen für', edit: 'Kunde bearbeiten', archived: 'Archivierte zeigen' } },
  { locale: 'en', secret: 'OBWGC2LOFVZXI4TJ', words: { create: 'Add customer', actions: 'Actions for', edit: 'Edit customer', archived: 'Show archived' } }
] as const

async function signIn(page: Page, account: typeof accounts[number]): Promise<void> {
  const email = `addressbook-${account.locale}@e2e.test`
  artisan('tinker', `--execute=${[
    `$u = App\\Models\\User::firstOrNew(["email" => "${email}"]);`,
    `$u->name = "Ada Adressbuch"; $u->password = "${PASSWORD}"; $u->role = App\\Enums\\UserRole::ADMIN;`,
    `$u->forceFill(["locale" => "${account.locale}", "email_verified_at" => now(), "approved_at" => now(), "two_factor_confirmed_at" => now(), "two_factor_secret" => Laravel\\Fortify\\Fortify::currentEncrypter()->encrypt("${account.secret}"), "two_factor_recovery_codes" => Laravel\\Fortify\\Fortify::currentEncrypter()->encrypt(json_encode(["addressbook-recovery"]))])->save(); echo "ok";`
  ].join(' ')}`)
  resetThrottles()
  await login(page, email)
  await expect(page.locator('input[autocomplete="one-time-code"], wa-input[autocomplete="one-time-code"]').first()).toBeVisible()
  await enterCode(page, await freshTotp(account.secret))
  await expect(page).toHaveURL(/\/$/)
}

/** Customers with every kind of address, one with a project and a draft of an invoice; returns the ids. */
function seed(prefix: string): { swiss: string, abroad: string, draft: string } {
  const out = artisan('tinker', `--execute=${[
    `App\\Models\\Customer::query()->where("notes", "like", "${prefix}%")->get()->each(function ($c) { DB::table("invoices")->where("customer_id", $c->id)->delete(); DB::table("projects")->where("customer_id", $c->id)->delete(); $c->delete(); });`,
    `$base = ["street" => "Seeweg", "house_number" => "12a", "postal_code" => "3000", "city" => "Bern", "country" => "CH", "locale" => "de"];`,
    `$swiss = App\\Models\\Customer::factory()->create([...$base, "company" => "${prefix} Alpen AG", "name" => "Erika Beispiel", "email" => "erika@example.com", "notes" => "${prefix} Zahlt innert 30 Tagen."]);`,
    `$abroad = App\\Models\\Customer::factory()->create([...$base, "company" => null, "name" => "${prefix} Berta Berlin", "house_number" => null, "postal_code" => "10115", "city" => "Berlin", "country" => "DE", "email" => null, "locale" => "en", "notes" => "${prefix}"]);`,
    `App\\Models\\Customer::factory()->archived()->create([...$base, "company" => "${prefix} Zuletzt GmbH", "name" => "Zoe Zuletzt", "notes" => "${prefix}"]);`,
    `$project = App\\Models\\Project::factory()->create(["name" => "${prefix} Webseite"]); DB::table("projects")->where("id", $project->id)->update(["customer_id" => $swiss->id]);`,
    `$draft = DB::table("invoices")->insertGetId(["customer_id" => $swiss->id, "status" => "draft", "currency" => "CHF", "total_cents" => 150000, "locale" => "de", "created_at" => now(), "updated_at" => now()]);`,
    `echo "IDS" . json_encode(["swiss" => (string) $swiss->id, "abroad" => (string) $abroad->id, "draft" => (string) $draft]);`
  ].join(' ')}`)

  return JSON.parse(out.split('IDS')[1]!.trim())
}

/** Photographs until two pictures in a row are the same: icons, fonts and dialogs have arrived. */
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

for (const account of accounts) {
  test(`pictures of the customers and of an invoice (${account.locale})`, async ({ page }) => {
    test.skip(!SCREENSHOT_DIR, 'only with SCREENSHOTS_DIR')
    test.setTimeout(240_000)
    mkdirSync(SCREENSHOT_DIR!, { recursive: true })
    const { words } = account
    const prefix = `Bild-${account.locale}`
    const { swiss, abroad, draft } = seed(prefix)
    await signIn(page, account)
    await page.context().addCookies([{ name: 'locale', value: account.locale, url: page.url() }])
    // Only the customers of this account: the other one works at the same time.
    const others = accounts.find(other => other.locale !== account.locale)!.locale
    await page.route('**/api', async (route) => {
      const response = await route.fetch()
      const body = await response.json() as { data?: { customers?: { company: string | null, name: string }[] } }

      if (body.data?.customers) {
        body.data.customers = body.data.customers.filter(customer => (customer.company ?? customer.name).startsWith(prefix) && !(customer.company ?? customer.name).startsWith(`Bild-${others}`))
      }

      await route.fulfill({ response, json: body })
    })

    for (const scheme of ['light', 'dark'] as const) {
      await page.emulateMedia({ colorScheme: scheme })
      resetThrottles()

      for (const width of [1280, 390]) {
        await page.setViewportSize({ width, height: 1300 })
        const name = `${account.locale}-${scheme}-${width}`
        const open = async (path: string, text: string) => {
          await page.goto(path)
          await expect(page.getByText(text).first()).toBeVisible()
          await page.waitForLoadState('networkidle')
          await page.mouse.move(width - 5, 1290)
        }

        await open('/billing/customers', `${prefix} Alpen AG`)
        await photograph(page, `${name}-list`)
        await page.locator(`wa-button:has(wa-icon[aria-label="${words.actions} ${prefix} Alpen AG"])`).click()
        await expect(page.locator('wa-dropdown-item', { hasText: words.edit }).first()).toBeVisible()
        await photograph(page, `${name}-list-menu`)
        await page.locator('wa-dropdown-item', { hasText: words.edit }).first().click()
        await expect(page.locator(`wa-dialog[label="${words.edit}"] wa-input[name="company"]`)).toBeVisible()
        await photograph(page, `${name}-form-edit`)
        await page.keyboard.press('Escape')
        await page.getByRole('button', { name: words.create }).first().click()
        await expect(page.locator(`wa-dialog[label="${words.create}"] wa-input[name="company"]`)).toBeVisible()
        await photograph(page, `${name}-form-new`)
        await page.keyboard.press('Escape')
        await page.locator('wa-switch', { hasText: words.archived }).click()
        await expect(page.getByText(`${prefix} Zuletzt GmbH`)).toBeVisible()
        await page.mouse.move(width - 5, 1290)
        await photograph(page, `${name}-list-archived`)
        await open(`/billing/customers/${swiss}`, 'Seeweg 12a')
        await photograph(page, `${name}-customer`)
        await open(`/billing/customers/${abroad}`, 'DE-10115 Berlin')
        await photograph(page, `${name}-customer-abroad`)
        await open(`/billing/invoices/${draft}`, `${prefix} Alpen AG`)
        await photograph(page, `${name}-invoice-draft`)
      }
    }
  })
}

test('type and phone of a customer, and the help hears of every step', async ({ page }) => {
  test.setTimeout(120_000)
  const watched = watch(page)
  const name = `Kontakt ${Date.now().toString(36)}`
  await signIn(page, accounts[0])
  await page.goto('/billing/customers')
  await page.evaluate(() => {
    const heard: string[] = []
    Object.assign(window, { heard })
    window.addEventListener('help:done', event => heard.push((event as CustomEvent<{ id: string }>).detail.id))
  })

  await page.locator('[data-help="addressbook.create"]').click()
  const dialog = page.locator('wa-dialog[label="Kunde anlegen"]')
  const kind = dialog.locator('wa-select[name="kind"]')
  await expect(kind).toHaveJSProperty('value', 'PERSON')
  await dialog.locator('wa-input[name="company"] input').fill(`${name} AG`)
  await expect(kind).toHaveJSProperty('value', 'ORGANIZATION')
  await dialog.locator('wa-input[name="name"] input').fill('Erika Beispiel')
  await dialog.locator('wa-input[name="street"] input').fill('Seeweg')
  await dialog.locator('wa-input[name="postalCode"] input').fill('3000')
  await dialog.locator('wa-input[name="city"] input').fill('Bern')
  await dialog.locator('wa-input[name="phone"] input').fill('anrufen')
  await expectAtMostOneDialog(page)
  await dialog.getByRole('button', { name: 'Speichern' }).click()
  // A number that is none is refused at its field, and nothing that was entered is lost.
  await expect(dialog.locator('wa-input[name="phone"] [data-form-error]')).toBeVisible()
  await expect(dialog.locator('wa-input[name="phone"] [data-form-error]')).toHaveText('Bitte eine Telefonnummer eingeben, zum Beispiel +41 31 000 00 00.')
  await dialog.locator('wa-input[name="phone"] input').fill('+41 31 000 00 00')
  await dialog.getByRole('button', { name: 'Speichern' }).click()
  await expect(dialog).toBeHidden()

  const menu = page.locator(`wa-button:has(wa-icon[aria-label="Aktionen für ${name} AG"])`)
  await menu.click()
  await page.locator('[data-help="addressbook.update"]:visible').click()
  const edit = page.locator('wa-dialog[label="Kunde bearbeiten"]')
  await expect(edit.locator('wa-input[name="phone"] input')).toHaveValue('+41 31 000 00 00')
  await edit.locator('wa-select[name="kind"]').click()
  await edit.getByRole('option', { name: 'Person' }).click()
  await edit.getByRole('button', { name: 'Speichern' }).click()
  await expect(edit).toBeHidden()

  await menu.click()
  await page.locator('[data-help="addressbook.archive"]:visible').click()
  await expect(page.getByRole('link', { name: `${name} AG` })).toHaveCount(0)
  expect(await page.evaluate(() => (window as unknown as { heard: string[] }).heard)).toEqual(['addressbook.create', 'addressbook.update', 'addressbook.archive'])

  await page.locator('wa-switch', { hasText: 'Archivierte zeigen' }).click()
  await page.getByRole('link', { name: `${name} AG` }).click()
  const card = page.locator('wa-card').filter({ has: page.getByRole('heading', { name: 'Adresse' }) })
  await expect(card).toContainText('+41 31 000 00 00')
  await expect(card).toContainText('Art: Person')

  // The refused phone number is the one answer with an error.
  expect(unexpected(watched)).toEqual([])
  resetThrottles()
})
