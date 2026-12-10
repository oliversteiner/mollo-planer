import { mkdirSync } from 'node:fs'
import { tmpdir } from 'node:os'
import { join } from 'node:path'
import type { Locator, Page } from '@playwright/test'
import { expect, test } from '@playwright/test'
import { enterCode, expectAtMostOneDialog, freshTotp, login, PASSWORD, resetThrottles, TOTP_SECRET } from './support/helpers'

/**
 * Auftrag 89 in the real interface (rule R1): «Projekt anlegen» from every page (menu «Projekte», command palette,
 * dashboard), and in «Neues Projekt» the members follow the rule of Projekt › Mitglieder: an agent has the role Agent,
 * fixed; a person never. Test data only; screenshots (R1) go to SCREENSHOTS_DIR, never into the repository.
 */
const SHOTS = process.env.SCREENSHOTS_DIR ?? join(tmpdir(), 'mollo-planer-project-create')

async function signIn(page: Page): Promise<void> {
  resetThrottles()
  await login(page, 'admin@e2e.test', PASSWORD)
  await expect(page.getByRole('heading', { name: 'Zweiter Faktor' })).toBeVisible()
  await enterCode(page, await freshTotp(TOTP_SECRET))
  await expect(page).toHaveURL(/\/$/)
}

async function shot(page: Page, name: string): Promise<void> {
  mkdirSync(SHOTS, { recursive: true })
  await page.addStyleTag({ content: '#nuxt-devtools-anchor { display: none !important; }' })
  await page.waitForTimeout(400)
  await page.screenshot({ path: join(SHOTS, `${name}.png`) })
}

/** Opens the command palette with its button (the page is hydrated when the button answers) and chooses the command. */
async function runCommand(page: Page, label: string): Promise<void> {
  await expect(async () => {
    await page.getByRole('button', { name: 'Suche öffnen' }).or(page.locator('[aria-label="Suche öffnen"], [title="Suche öffnen"] button')).first().click()
    await expect(page.locator('#command-search')).toBeVisible({ timeout: 1500 })
  }).toPass({ timeout: 15_000 })
  await page.locator('.command-item', { hasText: label }).first().click()
}

/** Both fields start at the same height (Auftrag 95: a hint at the role field pushed it off the line). */
async function expectOneLine(person: Locator, role: Locator): Promise<void> {
  const [a, b] = [await person.boundingBox(), await role.boundingBox()]

  expect(Math.abs(a!.y - b!.y)).toBeLessThan(2)
}

async function createAgent(page: Page, name: string): Promise<void> {
  await page.goto('/admin/agents')
  await page.getByRole('button', { name: 'Agent anlegen' }).first().click()
  await page.locator('#agent-create-form wa-input').first().locator('input').fill(name)
  await page.getByRole('button', { name: 'Anlegen', exact: true }).click()
  await expect(page.locator('wa-dialog[open]')).toHaveCount(0)
}

test.describe('Neues Projekt: Zugang und Mitglieder (Auftrag 89)', () => {
  test.setTimeout(120_000)

  test.beforeEach(async ({ page }) => {
    await signIn(page)
  })

  test('the command «Projekt anlegen» opens the dialog on a page other than the list; a project with an agent and a person', async ({ page }) => {
    const agent = `Robo ${Date.now().toString(36)}`
    const projectName = `Neu ${Date.now().toString(36)}`

    await createAgent(page, agent)
    // Not the page «Projekte»: the command is there on every page.
    await page.goto('/my-tasks')
    await runCommand(page, 'Projekt anlegen')

    const dialog = page.locator('wa-dialog[open]')
    await expect(dialog).toHaveCount(1)
    await expectAtMostOneDialog(page)
    await dialog.locator('wa-input[name="name"] input').fill(projectName)

    // The agent: role Agent, fixed, with the reason.
    const role = dialog.locator('.create-members-add wa-select')
    await dialog.getByLabel('Person').first().click()
    await page.getByRole('option', { name: new RegExp(agent) }).click()
    await expect(role).toHaveJSProperty('value', 'agent')
    await expect(role).toHaveAttribute('disabled', /.*/)
    // Auftrag 95: the hint is under the whole row; «Person» and «Projektrolle» stay on one line.
    await expect(dialog.locator('.member-add-hint')).toHaveText('Agenten haben immer die Rolle Agent.')
    await expectOneLine(dialog.locator('.create-members-add wa-combobox').first(), role)
    await dialog.getByRole('button', { name: 'Hinzufügen' }).scrollIntoViewIfNeeded()
    await shot(page, 'de-neues-projekt-agent-rolle-fest')
    await dialog.getByRole('button', { name: 'Hinzufügen' }).click()

    // A person: «Agent» is not offered.
    await dialog.getByLabel('Person').first().click()
    await page.getByRole('option', { name: /Mia Member/ }).click()
    await expect(role).not.toHaveAttribute('disabled', /.*/)
    await role.click()
    await expect(page.getByRole('option', { name: 'Agent', exact: true })).toHaveCount(0)
    await page.keyboard.press('Escape')
    await dialog.getByRole('button', { name: 'Hinzufügen' }).click()
    await expect(dialog.locator('.create-member')).toHaveCount(3)
    await shot(page, 'de-neues-projekt-mitglieder')

    await dialog.getByRole('button', { name: 'Anlegen', exact: true }).click()
    await expect(page).toHaveURL(/\/projects\/\d+/)

    // Under Projekt › Mitglieder both have the right role.
    await page.goto(`${new URL(page.url()).pathname.replace(/\/$/, '')}/members`)
    const agentRow = page.locator('.members-row', { hasText: agent })
    await expect(agentRow.locator('wa-select')).toHaveAttribute('disabled', /.*/)
    await expect(agentRow.locator('wa-select')).toHaveJSProperty('value', 'agent')
    const personRow = page.locator('.members-row', { hasText: 'Mia Member' })
    await expect(personRow.locator('wa-select')).not.toHaveJSProperty('value', 'agent')
    await shot(page, 'de-projekt-mitglieder-nach-anlegen')
  })

  test('menu entry «Projekte» and the button on the dashboard open the list and the dialog', async ({ page }) => {
    await page.getByRole('link', { name: 'Projekte', exact: true }).click()
    await expect(page).toHaveURL(/\/projects$/)
    await shot(page, 'de-menue-projekte')

    await page.goto('/')
    await page.locator('wa-card', { hasText: 'Projekte' }).getByRole('button', { name: 'Projekt anlegen' }).click()
    await expect(page.locator('wa-dialog[open]')).toHaveCount(1)
    await shot(page, 'de-dashboard-neues-projekt')
  })

  test('narrow window (390 px): the menu closes after a link was chosen (Auftrag 95)', async ({ page }) => {
    await page.setViewportSize({ width: 390, height: 844 })
    await page.goto('/')
    const toggle = page.locator('wa-page').locator('[part~="navigation-toggle"]')
    const drawer = page.locator('wa-page').locator('wa-drawer.navigation-drawer')

    await expect(async () => {
      await toggle.click()
      await expect(drawer).toHaveAttribute('open', '', { timeout: 1500 })
    }).toPass({ timeout: 15_000 })
    await shot(page, 'de-schmal-390-menue-offen')

    await page.getByRole('link', { name: 'Projekte', exact: true }).click()
    await expect(page).toHaveURL(/\/projects$/)
    await expect(drawer).not.toHaveAttribute('open', '')
    await expect(page.getByRole('heading', { name: 'Projekte', level: 1 })).toBeVisible()
    await shot(page, 'de-schmal-390-menue-nach-wahl')
  })

  test('narrow window (390 px): the dialog with its members', async ({ page }) => {
    await page.setViewportSize({ width: 390, height: 844 })
    await page.goto('/')
    await runCommand(page, 'Projekt anlegen')
    await expect(page.locator('wa-dialog[open]')).toHaveCount(1)
    await page.locator('wa-dialog[open]').getByLabel('Person').first().scrollIntoViewIfNeeded()
    await shot(page, 'de-schmal-390-neues-projekt')
  })
})
