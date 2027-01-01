import { mkdirSync } from 'node:fs'
import { tmpdir } from 'node:os'
import { join } from 'node:path'
import { expect, test } from '@playwright/test'
import type { Page } from '@playwright/test'
import { addVirtualAuthenticator, artisan, confirmPasswordIfAsked, enterCode, expectAtMostOneDialog, expirePasswordConfirmation, freshTotp, login, logout, openAdmin, PASSWORD, resetThrottles, seedAccount, uniqueEmail } from './support/helpers'

/**
 * Auftrag 111 in the real interface (rule R1): an admin deactivates a person, their open page ends and no login works;
 * after reactivating, the same password and the same factor work again.
 */

/** Screenshots for the acceptance (next-work/abnahme/111/), never into the repository. */
const SCREENSHOT_DIR = process.env.SCREENSHOTS_DIR ?? join(tmpdir(), 'mollo-planer-deactivate')

async function shot(page: Page, name: string): Promise<void> {
  mkdirSync(SCREENSHOT_DIR, { recursive: true })
  await page.screenshot({ path: join(SCREENSHOT_DIR, `${name}.png`) })
}

async function signIn(page: Page, email: string, secret: string): Promise<void> {
  resetThrottles()
  await login(page, email)
  await expect(page.getByRole('heading', { name: 'Zweiter Faktor' })).toBeVisible()
  await enterCode(page, await freshTotp(secret))
  await expect(page.getByRole('heading', { name: /Guten (Morgen|Tag|Abend)/ })).toBeVisible()
}

/** Chooses an entry in the menu of the person. */
async function choose(page: Page, email: string, entry: string): Promise<void> {
  await page.locator('.users-row', { hasText: email }).locator('wa-button').first().click()
  await page.locator('wa-dropdown-item:visible', { hasText: entry }).first().click()
}

test('deactivate a person, no way in, reactivate, back in', async ({ page, browser }) => {
  const email = uniqueEmail('deaktiviert')
  const { secret } = seedAccount(email)
  artisan('tinker', `--execute=App\\Models\\User::where("email", "${email}")->update(["name" => "Tina Test"]);`)
  await signIn(page, email, secret)

  const admin = await openAdmin(browser)
  await admin.page.goto('/admin/users')
  await expect(admin.page.locator('.users-row', { hasText: email })).toBeVisible()
  expirePasswordConfirmation()

  await choose(admin.page, email, 'Deaktivieren')
  const dialog = admin.page.locator('wa-dialog[open]')
  await expect(dialog).toContainText('Anmeldung und Zugänge enden sofort.')
  await shot(admin.page, 'de-hell-dialog-deaktivieren')
  await dialog.getByRole('button', { name: 'Deaktivieren', exact: true }).click()
  await expect(dialog.locator('input[type="password"]')).toBeVisible()
  await expectAtMostOneDialog(admin.page)
  await shot(admin.page, 'de-hell-dialog-passwort')
  await dialog.locator('input[type="password"]').fill(PASSWORD)
  await dialog.getByRole('button', { name: 'Bestätigen' }).click()
  await expect(admin.page.getByText('Tina Test ist deaktiviert.').first()).toBeVisible()
  await expect(admin.page.locator('wa-dialog[open]')).toHaveCount(0)

  // Own group, folded, with the count.
  const group = admin.page.locator('wa-details', { hasText: 'Deaktiviert' })
  await expect(admin.page.locator('.users-section .users-row', { hasText: email })).toHaveCount(0)
  await group.locator('[slot="summary"]').click()
  await expect(group.locator('.users-row', { hasText: email })).toContainText('Deaktiviert')
  await group.scrollIntoViewIfNeeded()
  await shot(admin.page, 'de-hell-liste')

  // The open page of the person ends with its next request.
  await page.goto('/projects')
  await expect(page).toHaveURL(/\/login/)

  // The login answers like to a wrong password, without asking for the code.
  resetThrottles()
  await login(page, email)
  await expect(page.getByText(/Diese Zugangsdaten|stimmen nicht|Zugangsdaten/).first()).toBeVisible()
  await expect(page.getByRole('heading', { name: 'Zweiter Faktor' })).toHaveCount(0)
  await shot(page, 'de-anmeldung-abgelehnt')

  // Dark, English and narrow.
  await admin.page.emulateMedia({ colorScheme: 'dark' })
  await admin.page.evaluate(() => document.documentElement.classList.add('wa-dark'))
  await shot(admin.page, 'de-dunkel-liste')
  await admin.page.evaluate(() => document.documentElement.classList.remove('wa-dark'))
  await admin.page.emulateMedia({ colorScheme: 'light' })

  await choose(admin.page, email, 'Reaktivieren')
  await expect(dialog).toContainText('Die Person kann sich wieder anmelden')
  await shot(admin.page, 'de-hell-dialog-reaktivieren')
  await dialog.getByRole('button', { name: 'Reaktivieren', exact: true }).click()
  await expect(admin.page.getByText('Tina Test ist reaktiviert.').first()).toBeVisible()
  await expect(admin.page.locator('.users-section .users-row', { hasText: email })).toBeVisible()

  // The same password and the same authenticator app.
  await signIn(page, email, secret)
  await admin.context.close()
})

test('the passkey of a deactivated person opens nothing and works again afterwards', async ({ page }) => {
  const email = uniqueEmail('passkey')
  seedAccount(email, { factor: 'none' })
  const set = (value: string) => artisan('tinker', `--execute=App\\Models\\User::where("email", "${email}")->update(["deactivated_at" => ${value}]);`)
  const greeting = page.getByRole('heading', { name: /Guten (Morgen|Tag|Abend)/ })
  const byPasskey = async () => {
    resetThrottles()
    await page.goto('/login')
    await page.getByRole('button', { name: 'Mit Passkey anmelden' }).click()
  }

  resetThrottles()
  await login(page, email)
  await addVirtualAuthenticator(page)
  await page.locator('.setup-choice', { hasText: 'Passkey einrichten' }).click()
  await page.getByRole('button', { name: 'Passkey hinzufügen' }).click()
  await confirmPasswordIfAsked(page)
  await page.getByRole('button', { name: 'Weiter' }).click()
  await expect(greeting).toBeVisible()
  await logout(page)

  set('now()')
  const answer = page.waitForResponse(response => response.url().endsWith('/passkeys/login') && response.request().method() === 'POST')
  await byPasskey()
  expect((await answer).status()).toBe(422)
  await expect(page).toHaveURL(/\/login/)
  await expect(greeting).toHaveCount(0)
  await expect(page.getByText(/Zugangsdaten/).first()).toBeVisible()
  await shot(page, 'de-passkey-abgelehnt')

  set('null')
  await byPasskey()
  await expect(greeting).toBeVisible()
})

test('English, dark and narrow', async ({ browser }) => {
  const email = uniqueEmail('former')
  seedAccount(email)
  artisan('tinker', `--execute=App\\Models\\User::where("email", "${email}")->update(["name" => "Frida Former", "deactivated_at" => now()]);`)
  resetThrottles()
  const { page, context } = await openAdmin(browser)
  await context.addCookies([{ name: 'locale', value: 'en', url: 'http://localhost:3000' }])
  await page.goto('/admin/users')
  const group = page.locator('wa-details', { hasText: 'Deactivated' })
  await group.locator('[slot="summary"]').click()
  await expect(group.locator('.users-row', { hasText: email })).toContainText('since')
  await shot(page, 'en-hell-liste')
  await page.emulateMedia({ colorScheme: 'dark' })
  await page.evaluate(() => document.documentElement.classList.add('wa-dark'))
  await choose(page, email, 'Reactivate')
  await expect(page.locator('wa-dialog[open]')).toContainText('The person can log in again')
  await page.waitForTimeout(400)
  await shot(page, 'en-dunkel-dialog-reaktivieren')
  await page.keyboard.press('Escape')
  await expect(page.locator('wa-dialog[open]')).toHaveCount(0)
  await page.setViewportSize({ width: 390, height: 844 })
  await expect(group.locator('.users-row', { hasText: email })).toBeVisible()
  await group.scrollIntoViewIfNeeded()
  await shot(page, 'en-schmal-390-liste')
  await context.close()
})
