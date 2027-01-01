import { mkdirSync } from 'node:fs'
import { tmpdir } from 'node:os'
import { join } from 'node:path'
import { expect, test } from '@playwright/test'
import type { Page } from '@playwright/test'
import { FRONTEND_URL } from './support/environment'
import { enterCode, expectAtMostOneDialog, expirePasswordConfirmation, freshTotp, login, PASSWORD, resetThrottles, TOTP_SECRET } from './support/helpers'

/**
 * Agents and their accesses on the page «Agenten» (Auftrag 78; before: Auftrag 55, rule R11: no dialog on top of another
 * one). Flow: create an agent in the dialog (it closes and opens nothing), open its page, the name of the access is
 * suggested, the token stays visible until «Abgelegt». The password is asked for in a field of the place that needs it,
 * never in a dialog of its own. The questions of revoking are in the row. Agents are made here with unique names: the
 * tests share one database.
 */

/** Screenshots for the pull request (rule R1), never into the repository. */
const SCREENSHOT_DIR = process.env.SCREENSHOTS_DIR ?? join(tmpdir(), 'mollo-planer-agent-access')

async function screenshot(page: Page, name: string): Promise<void> {
  mkdirSync(SCREENSHOT_DIR, { recursive: true })
  await page.screenshot({ path: join(SCREENSHOT_DIR, `${name}.png`) })
}

async function signIn(page: Page): Promise<void> {
  // Several sign-ins of the same account in a row would meet the throttle of the login.
  resetThrottles()
  await login(page, 'admin@e2e.test', PASSWORD)
  await expect(page.getByRole('heading', { name: 'Zweiter Faktor' })).toBeVisible()
  await enterCode(page, await freshTotp(TOTP_SECRET))
  await expect(page).toHaveURL(/\/$/)
}

/** The section «Zugänge» on the page of the agent. */
function accessContent(page: Page) {
  return page.locator('#zugaenge')
}

function uniqueAgent(): string {
  return `Agent ${Date.now().toString(36)}`
}

/** What the section suggests as the name of an access for this agent. */
function suggestedName(agent: string, counter = ''): string {
  return `MOLLOPLANER_${agent.toUpperCase().replace(/[^A-Z0-9]+/g, '_')}_TOKEN${counter}`
}

/** Step 1: the agent is made in one dialog, which closes and opens nothing else; the row is marked. */
async function createAgent(page: Page, name: string): Promise<void> {
  await page.goto('/admin/agents')
  await page.getByRole('button', { name: 'Agent anlegen' }).first().click()
  await page.locator('#agent-create-form wa-input').first().locator('input').fill(name)
  await page.getByRole('button', { name: 'Anlegen', exact: true }).click()
  await expect(page.locator('wa-dialog[open]')).toHaveCount(0)
}

/** Step 2: the name in the row opens the page of the agent. */
async function openAgentPage(page: Page, agent: string): Promise<void> {
  await page.locator('.agent-row', { hasText: agent }).getByRole('link', { name: agent }).click()
  await expect(page.getByRole('heading', { level: 1, name: agent })).toBeVisible()
  await expectAtMostOneDialog(page)
}

function nameInput(page: Page) {
  return accessContent(page).locator('.access-form wa-input input')
}

async function makeAccess(page: Page): Promise<void> {
  await accessContent(page).locator('.access-form').getByRole('button', { name: 'Zugang erzeugen' }).click()
}

/** The password field in the section (never a dialog of its own). */
function passwordField(page: Page) {
  return accessContent(page).locator('.password-confirm')
}

async function answerPassword(page: Page): Promise<void> {
  const field = passwordField(page)

  await expect(field).toBeVisible()
  await expectAtMostOneDialog(page)
  await field.locator('wa-input input').fill(PASSWORD)
  await field.getByRole('button', { name: 'Bestätigen' }).click()
}

test.describe('Agent anlegen und Zugang einrichten', () => {
  test.beforeEach(async ({ context }) => {
    await context.grantPermissions(['clipboard-read', 'clipboard-write'])
  })

  test('Ablauf: Agent anlegen, Dialog zu, Seite des Agenten, Name vorbelegt, Token sichtbar, kopieren, Abgelegt', async ({ page }) => {
    test.setTimeout(120_000)
    const agent = uniqueAgent()

    await signIn(page)
    await createAgent(page, agent)

    // Step 1 is done: no second dialog, the row is marked and shows «Zugang einrichten».
    const row = page.locator('.agent-row', { hasText: agent })
    await expect(row).toHaveAttribute('data-new', '')
    await expect(row.locator('[data-agent-access] wa-icon')).toHaveAttribute('aria-label', 'Zugang einrichten')
    await screenshot(page, '1-agent-created-row')

    await openAgentPage(page, agent)
    await expect(nameInput(page)).toHaveValue(suggestedName(agent))
    await makeAccess(page)

    const content = accessContent(page)
    await expect(content.getByText('Wird nicht mehr angezeigt.')).toBeVisible()
    await page.waitForTimeout(1000)
    await expect(content.getByText('Wird nicht mehr angezeigt.')).toBeVisible()
    await expectAtMostOneDialog(page)
    await content.locator('.access-token').scrollIntoViewIfNeeded()
    await screenshot(page, '2-token-light')
    await page.emulateMedia({ colorScheme: 'dark' })
    await screenshot(page, '3-token-dark')
    await page.emulateMedia({ colorScheme: 'light' })

    const token = await content.locator('.access-token input').inputValue()
    expect(token).toMatch(/^\d+\|/)
    await content.locator('wa-button:has(wa-icon[aria-label="Zugang kopieren"])').click()
    expect(await page.evaluate(() => navigator.clipboard.readText())).toBe(token)

    await content.getByRole('button', { name: 'Abgelegt', exact: true }).click()
    await expect(content.getByText('Wird nicht mehr angezeigt.')).toBeHidden()
    await expect(content.locator('.access-name', { hasText: suggestedName(agent) })).toBeVisible()
    // The next access already has its suggestion: the name is taken.
    await expect(nameInput(page)).toHaveValue(suggestedName(agent, '_02'))
  })

  test('Anleitung «Token ablegen»: auf der Seite des Agenten und im Dialog, Reiter wechseln, nie das Token (Auftrag 145)', async ({ page, context }) => {
    test.setTimeout(150_000)
    const agent = uniqueAgent()

    await signIn(page)
    await createAgent(page, agent)
    await openAgentPage(page, agent)
    const hideToasts = () => page.addStyleTag({ content: 'wa-toast { display: none !important }' })
    await hideToasts()

    const guide = accessContent(page).locator('[data-help="agent.storeToken"]')
    await guide.getByRole('button', { name: 'Token im Schlüsselbund ablegen' }).click()
    // The open tab is the one of the system the browser runs on.
    await expect(guide.getByText(/^security add-generic-password|^sudo apt install/).filter({ visible: true }).first()).toBeVisible()
    await guide.locator('wa-tab', { hasText: 'macOS' }).click()
    await expect(guide.getByText(`security add-generic-password -U -a "$USER" -s ${suggestedName(agent)} -w`)).toBeVisible()
    await guide.scrollIntoViewIfNeeded()
    await screenshot(page, 'de-seite-macos')

    await makeAccess(page)
    await expect(accessContent(page).getByText('Wird nicht mehr angezeigt.')).toBeVisible()
    const token = await accessContent(page).locator('.access-token input').inputValue()
    await guide.getByRole('button', { name: 'Token im Schlüsselbund ablegen' }).click()
    await guide.locator('wa-tab', { hasText: 'nur Terminal' }).click()
    await expect(guide.getByText(`pass insert ${suggestedName(agent)}`)).toBeVisible()
    expect(await guide.innerHTML()).not.toContain(token)
    await page.setViewportSize({ width: 390, height: 844 })
    await guide.locator('wa-tab-group').scrollIntoViewIfNeeded()
    await screenshot(page, 'de-seite-terminal-390')
    await page.setViewportSize({ width: 1280, height: 800 })
    await accessContent(page).getByRole('button', { name: 'Abgelegt', exact: true }).click()

    // The dialog «Agent anlegen» with «Zugang gleich hier erzeugen».
    await context.addCookies([{ name: 'locale', value: 'en', url: FRONTEND_URL }])
    await page.goto('/admin/agents')
    await page.getByRole('button', { name: 'Create agent' }).first().click()
    await page.locator('#agent-create-form wa-input').first().locator('input').fill(uniqueAgent())
    const withAccess = page.locator('#agent-create-form wa-checkbox', { hasText: 'Create access here now' })
    await withAccess.locator('[part~="control"]').click()
    await expect(withAccess).toHaveJSProperty('checked', true)
    await page.getByRole('button', { name: 'Create', exact: true }).click()
    await hideToasts()

    const dialog = page.locator('wa-dialog[open]')
    const inDialog = dialog.locator('[data-help="agent.storeToken"]')
    await inDialog.getByRole('button', { name: 'Store this token in your keychain' }).click()
    await inDialog.locator('wa-tab', { hasText: 'Linux (desktop)' }).click()
    await expect(inDialog.getByText('sudo apt install libsecret-tools')).toBeVisible()
    await expectAtMostOneDialog(page)
    await screenshot(page, 'en-dialog-desktop')
    await page.setViewportSize({ width: 390, height: 844 })
    await inDialog.getByText('sudo apt install libsecret-tools').scrollIntoViewIfNeeded()
    await screenshot(page, 'en-dialog-desktop-390')

    // Closing the details does not close the dialog with the token.
    await inDialog.getByRole('button', { name: 'Store this token in your keychain' }).click()
    await expect(inDialog.getByText('sudo apt install libsecret-tools')).toBeHidden()
    await expect(dialog.getByText('Shown only once.')).toBeVisible()
  })

  test('Name des Zugangs: Vorbelegung ändern, leer gibt einen Fehler am Feld und sendet nichts', async ({ page }) => {
    test.setTimeout(120_000)
    const agent = uniqueAgent()

    await signIn(page)
    await createAgent(page, agent)
    await openAgentPage(page, agent)

    let sent = 0
    await page.route(url => new URL(url).pathname === '/api', async (route) => {
      if ((route.request().postData() ?? '').includes('CreateAgentToken')) {
        sent++
      }
      await route.continue()
    })

    await nameInput(page).fill('')
    await makeAccess(page)
    await expect(accessContent(page).getByText('Name fehlt.')).toBeVisible()
    expect(sent).toBe(0)

    await nameInput(page).fill('Mein Laptop')
    await expect(accessContent(page).getByText('Name fehlt.')).toBeHidden()
    await makeAccess(page)
    await expect(accessContent(page).getByText('Wird nicht mehr angezeigt.')).toBeVisible()
    await expect(accessContent(page).locator('.access-name', { hasText: 'Mein Laptop' })).toBeVisible()
    expect(sent).toBe(1)
    await screenshot(page, '5-name-missing')
  })

  test('Passwort nötig: das Feld erscheint im Abschnitt, danach läuft die Aktion ohne zweiten Klick', async ({ page }) => {
    test.setTimeout(120_000)
    const agent = uniqueAgent()

    await signIn(page)
    await createAgent(page, agent)
    await openAgentPage(page, agent)

    expirePasswordConfirmation()
    await makeAccess(page)

    await expect(passwordField(page)).toBeVisible()
    await expectAtMostOneDialog(page)
    await expect(accessContent(page).getByText('Wird nicht mehr angezeigt.')).toBeHidden()
    await screenshot(page, '6-password-field')

    await answerPassword(page)

    await expect(accessContent(page).getByText('Wird nicht mehr angezeigt.')).toBeVisible()
    await expect(passwordField(page)).toBeHidden()
    await expectAtMostOneDialog(page)
    expect(await accessContent(page).locator('.access-token input').inputValue()).toMatch(/^\d+\|/)
  })

  test('abgebrochenes Passwortfeld: nichts erzeugt, die Seite bleibt, das Eingegebene auch', async ({ page }) => {
    test.setTimeout(120_000)
    const agent = uniqueAgent()

    await signIn(page)
    await createAgent(page, agent)
    await openAgentPage(page, agent)

    expirePasswordConfirmation()
    await nameInput(page).fill('Mein Server')
    await makeAccess(page)
    await expect(passwordField(page)).toBeVisible()
    await passwordField(page).getByRole('button', { name: 'Abbrechen' }).click()

    await expect(passwordField(page)).toBeHidden()
    await expect(nameInput(page)).toHaveValue('Mein Server')
    await expect(accessContent(page).getByText('Noch kein Zugang.')).toBeVisible()
    await expect(accessContent(page).getByText('Wird nicht mehr angezeigt.')).toBeHidden()
    await expectAtMostOneDialog(page)
  })

  test('falsches Passwort: die Meldung steht am Feld, nichts wird erzeugt', async ({ page }) => {
    test.setTimeout(120_000)
    const agent = uniqueAgent()

    await signIn(page)
    await createAgent(page, agent)
    await openAgentPage(page, agent)

    expirePasswordConfirmation()
    await makeAccess(page)
    const field = passwordField(page)

    await field.locator('wa-input input').fill('falsches-passwort-1')
    await field.getByRole('button', { name: 'Bestätigen' }).click()

    await expect(field).toBeVisible()
    await expect(field.getByText('Das Passwort ist falsch.')).toBeVisible()
    await expect(field.locator('wa-input')).toHaveAttribute('data-invalid', '')
    await expect(accessContent(page).getByText('Wird nicht mehr angezeigt.')).toBeHidden()
  })

  test('Zugang widerrufen: die Rückfrage steht in der Zeile, abbrechen und bestätigen, auch mit Passwortfeld', async ({ page }) => {
    test.setTimeout(150_000)
    const agent = uniqueAgent()

    await signIn(page)
    await createAgent(page, agent)
    await openAgentPage(page, agent)
    await makeAccess(page)
    await accessContent(page).getByRole('button', { name: 'Abgelegt', exact: true }).click()

    const content = accessContent(page)
    const row = content.locator('.access-row', { hasText: suggestedName(agent) })

    // Cancel: the question goes, nothing is revoked.
    await row.locator('wa-button:has(wa-icon[aria-label^="Zugang"])').click()
    await expect(content.locator('.access-question')).toContainText('widerrufen?')
    await expectAtMostOneDialog(page)
    await screenshot(page, '7-revoke-question')
    await content.locator('.access-question').getByRole('button', { name: 'Abbrechen' }).click()
    await expect(content.locator('.access-question')).toBeHidden()
    await expect(row).toBeVisible()

    // Confirm with an old password confirmation: the field is in the row, no dialog at all.
    expirePasswordConfirmation()
    await row.locator('wa-button:has(wa-icon[aria-label^="Zugang"])').click()
    await content.locator('.access-question').getByRole('button', { name: 'Widerrufen' }).click()
    const field = content.locator('.access-question .password-confirm')

    await expect(field).toBeVisible()
    await expectAtMostOneDialog(page)
    await field.locator('wa-input input').fill(PASSWORD)
    await field.getByRole('button', { name: 'Bestätigen' }).click()

    await expect(content.locator('.access-row', { hasText: suggestedName(agent) })).toHaveCount(0)
    await expect(content.getByText('Noch kein Zugang.')).toBeVisible()
    await expectAtMostOneDialog(page)
  })

  test('langsame Antwort: Doppelklick macht einen Zugang, das Token bleibt sichtbar', async ({ page }) => {
    test.setTimeout(120_000)
    const agent = uniqueAgent()

    await signIn(page)
    await createAgent(page, agent)
    await openAgentPage(page, agent)

    // The server takes its time to make the access. The GraphQL endpoint of the app is /api (plugins/api.ts).
    let made = 0
    await page.route(url => new URL(url).pathname === '/api', async (route) => {
      if ((route.request().postData() ?? '').includes('CreateAgentToken')) {
        made++
        await new Promise(resolve => setTimeout(resolve, 2500))
      }
      await route.continue()
    })

    const content = accessContent(page)
    const create = content.locator('.access-form').getByRole('button', { name: 'Zugang erzeugen' })
    await create.dblclick()

    await expect(content.getByText('Wird nicht mehr angezeigt.')).toBeVisible({ timeout: 15_000 })
    expect(await content.locator('.access-token input').inputValue()).toMatch(/^\d+\|/)
    expect(made).toBe(1)
    await expect(content.locator('.access-name')).toHaveCount(1)

    // While the token is on screen there is no second one that could replace it: first «Abgelegt».
    await expect(create).toHaveAttribute('disabled', '')
  })
})
