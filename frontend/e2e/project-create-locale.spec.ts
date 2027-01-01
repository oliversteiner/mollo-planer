import { mkdirSync } from 'node:fs'
import { tmpdir } from 'node:os'
import { join } from 'node:path'
import type { Page } from '@playwright/test'
import { expect, test } from '@playwright/test'
import { enterCode, fillField, freshTotp, PASSWORD, resetThrottles, TOTP_SECRET } from './support/helpers'

/**
 * Auftrag 170: «New project» and «Create template» suggest the language of the interface (here: the language of the browser, no cookie),
 * and the person can still choose the other one. Screenshots (R1) go to SCREENSHOTS_DIR, never into the repository.
 */
const SHOTS = process.env.SCREENSHOTS_DIR ?? join(tmpdir(), 'mollo-planer-project-create-locale')

const interfaces = {
  'en-GB': { signIn: 'Sign in', open: 'New project', submit: 'Create', cancel: 'Cancel', suggested: 'EN', label: 'English', template: 'Create template' },
  'de-CH': { signIn: 'Anmelden', open: 'Projekt anlegen', submit: 'Anlegen', cancel: 'Abbrechen', suggested: 'DE', label: 'Deutsch', template: 'Vorlage anlegen' }
} as const

async function openDialog(page: Page, language: keyof typeof interfaces) {
  const words = interfaces[language]

  resetThrottles()
  await page.goto('/login')
  await page.waitForLoadState('networkidle')
  await fillField(page, 'email', 'admin@e2e.test')
  await fillField(page, 'password', PASSWORD)
  await page.getByRole('button', { name: words.signIn, exact: true }).click()
  await enterCode(page, await freshTotp(TOTP_SECRET))
  await expect(page).toHaveURL(/\/$/)
  await page.goto('/projects')
  await page.getByRole('button', { name: words.open }).first().click()

  const dialog = page.locator('wa-dialog[open]')
  await expect(dialog).toHaveCount(1)

  return { dialog, words, locale: dialog.locator('wa-select[name="locale"]') }
}

async function shot(page: Page, name: string): Promise<void> {
  mkdirSync(SHOTS, { recursive: true })
  await page.addStyleTag({ content: '#nuxt-devtools-anchor { display: none !important; }' })
  await page.locator('wa-select[name="locale"]').first().scrollIntoViewIfNeeded()
  await page.waitForTimeout(400)
  await page.screenshot({ path: join(SHOTS, `${name}.png`) })
}

for (const [language, name] of [['en-GB', '1-oberflaeche-englisch'], ['de-CH', '2-oberflaeche-deutsch']] as const) {
  test.describe(`interface in ${language}`, () => {
    test.use({ locale: language })
    test.setTimeout(120_000)

    test(`suggests ${interfaces[language].label}`, async ({ page }) => {
      const { dialog, locale, words } = await openDialog(page, language)

      await expect(locale).toHaveJSProperty('value', words.suggested)
      await expect(locale.locator('input[part~="display-input"]')).toHaveValue(words.label)
      await shot(page, name)

      // Closed with the other language chosen, opened again: the suggestion is back.
      await locale.click()
      await locale.getByRole('option').filter({ hasNotText: words.label }).click()
      await expect(locale).not.toHaveJSProperty('value', words.suggested)
      await dialog.getByRole('button', { name: words.cancel, exact: true }).click()
      await expect(page.locator('wa-dialog[open]')).toHaveCount(0)
      await page.getByRole('button', { name: words.open }).first().click()
      await expect(locale).toHaveJSProperty('value', words.suggested)

      // A new template starts the same way.
      await page.goto('/templates')
      await page.getByRole('button', { name: words.template }).first().click()
      const templateLocale = page.locator('wa-dialog.template-dialog[open] wa-select[name="locale"]')
      await expect(templateLocale).toHaveJSProperty('value', words.suggested)
      await expect(templateLocale.locator('input[part~="display-input"]')).toHaveValue(words.label)
      await shot(page, name.replace('oberflaeche', 'neue-vorlage'))
    })
  })
}

test.describe('the suggestion can be changed', () => {
  test.setTimeout(120_000)

  test('the project has the language that was chosen', async ({ page }) => {
    const { dialog, locale, words } = await openDialog(page, 'de-CH')
    const projectName = `Sprache ${Date.now().toString(36)}`

    await dialog.locator('wa-input[name="name"] input').fill(projectName)
    await locale.click()
    await locale.getByRole('option', { name: 'Englisch' }).click()
    await expect(locale).toHaveJSProperty('value', 'EN')
    await shot(page, '3-auswahl-geaendert')
    await dialog.getByRole('button', { name: words.submit, exact: true }).click()

    await expect(page).toHaveURL(/\/projects\/\d+$/)
    await page.goto(`${page.url()}/settings`)
    await expect(page.locator('wa-select[name="locale"]')).toHaveJSProperty('value', 'EN')
    await shot(page, '3b-projekt-gespeichert')
  })
})
