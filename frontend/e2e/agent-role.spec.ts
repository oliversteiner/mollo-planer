import { mkdirSync } from 'node:fs'
import { tmpdir } from 'node:os'
import { join } from 'node:path'
import { expect, test } from '@playwright/test'
import type { Page } from '@playwright/test'
import { enterCode, expectAtMostOneDialog, freshTotp, login, PASSWORD, resetThrottles, TOTP_SECRET } from './support/helpers'

/**
 * Auftrag 58 in the real interface (rule R1): an agent is made without an address and shows its identifier
 * («Kennung»); in the dialog of its access the role is fixed, choosing a project assigns it at once and «Fertig» loses
 * nothing (H1, rule R2); one «Fertig» per dialog; under Projekt → Mitglieder an agent gets the role Agent, fixed,
 * a person never sees the role Agent.
 */

/** Screenshots for the acceptance (next-work/abnahme/58/), never into the repository. */
const SCREENSHOT_DIR = process.env.SCREENSHOTS_DIR ?? join(tmpdir(), 'mollo-planer-agent-role')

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

function slug(name: string): string {
  return name.toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, '')
}

async function createAgent(page: Page, name: string): Promise<void> {
  await page.goto('/admin/agents')
  await page.getByRole('button', { name: 'Agent anlegen' }).first().click()
  // No field for an address and no preview of the identifier: the name, the projects and the model.
  await expect(page.locator('#agent-create-form')).not.toContainText('agent.invalid')
  await page.locator('#agent-create-form wa-input').first().locator('input').fill(name)
  await screenshot(page, 'de-agent-anlegen-ohne-email')
  await page.getByRole('button', { name: 'Anlegen', exact: true }).click()
  await expect(page.locator('wa-dialog[open]')).toHaveCount(0)
}

test.describe('Agenten: Rolle fest, Kennung statt E-Mail (Auftrag 58)', () => {
  test.beforeEach(async ({ page }) => {
    await signIn(page)
  })

  test('Agent anlegen ohne E-Mail, Kennung nur in der ID-Pille, Projekt ankreuzen und speichern', async ({ page }) => {
    const agent = `Robo ${Date.now().toString(36)}`
    const identifier = `${slug(agent)}@agent.invalid`

    await createAgent(page, agent)
    const row = page.locator('.agent-row', { hasText: agent })
    // The list says «ID»; the identifier is in the label of the pill.
    await expect(row.locator('.agent-id')).toHaveText('ID')
    await expect(row.locator('.agent-id')).toHaveAttribute('aria-label', `Kennung: ${identifier}`)
    await screenshot(page, 'de-liste-kennung')

    await row.getByRole('link', { name: agent }).click()
    await expect(page.getByText(`Kennung: ${identifier}`)).toBeVisible()

    // A project is ticked and saved with «Projekte speichern»; nothing happens before.
    const list = page.locator('.agent-projects')
    const first = list.locator('wa-checkbox').first()
    const projectName = (await first.textContent())!.trim()
    await first.click()
    await expect(page.locator('.projects-summary')).toContainText(`Hinzu: ${projectName}.`)
    await screenshot(page, 'de-projekte-angekreuzt')
    await page.getByRole('button', { name: 'Projekte speichern' }).click()
    await expect(page.locator('.projects-summary')).toBeEmpty()

    // After a reload the project is still ticked (H1: nothing is lost without a word).
    await page.reload()
    await expect(page.locator('.agent-projects wa-checkbox', { hasText: projectName })).toHaveJSProperty('checked', true)
    await expectAtMostOneDialog(page)
  })

  test('Projekt → Mitglieder: Agent mit fester Rolle «Agent», Mensch ohne «Agent» in der Liste', async ({ page }) => {
    const agent = `Robo ${Date.now().toString(36)}`
    await createAgent(page, agent)

    await page.goto('/projects/1/members')
    const add = page.locator('.members-add')
    const role = add.locator('wa-select')

    // A person (every person of the tests is a member already: the row of Mia, and the form before a choice): no «Agent».
    await page.getByLabel('Projektrolle von Mia Member').first().click()
    await expect(page.getByRole('option', { name: 'Mitglied' })).toBeVisible()
    await expect(page.getByRole('option', { name: 'Agent', exact: true })).toHaveCount(0)
    await screenshot(page, 'de-mitglieder-mensch-ohne-agent')
    await page.keyboard.press('Escape')
    await expect(role).not.toHaveAttribute('disabled', /.*/)

    // An agent: role Agent, fixed, with the reason.
    await page.getByLabel('Person').first().click()
    await page.getByRole('option', { name: new RegExp(agent) }).click()
    await expect(role).toHaveJSProperty('value', 'agent')
    await expect(role).toHaveAttribute('disabled', /.*/)
    await expect(page.locator('.member-add-hint')).toHaveText('Agenten haben immer die Rolle Agent.')
    await screenshot(page, 'de-mitglieder-agent-rolle-fest')

    await add.getByRole('button', { name: 'Hinzufügen' }).click()
    const memberRow = page.locator('.members-row', { hasText: agent })
    await expect(memberRow).toContainText('Kennung:')
    await expect(memberRow.locator('wa-select')).toHaveAttribute('disabled', /.*/)
    await screenshot(page, 'de-mitglieder-agent-in-liste')
  })
})
