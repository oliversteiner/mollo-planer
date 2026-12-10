import { mkdirSync } from 'node:fs'
import { tmpdir } from 'node:os'
import { join } from 'node:path'
import type { Page } from '@playwright/test'
import { expect, test } from '@playwright/test'
import { enterCode, freshTotp, login, PASSWORD, resetThrottles, TOTP_SECRET } from './support/helpers'

/**
 * Auftrag 79 in the real interface (rule R1): the tab «Agent einsetzen» shows the steps with the commands of the command
 * line tool, for the address of the Planer itself, instead of «Der Startbefehl folgt». Test data only; screenshots go to
 * SCREENSHOTS_DIR, never into the repository.
 */
const SHOTS = process.env.SCREENSHOTS_DIR ?? join(tmpdir(), 'mollo-planer-agent-launch')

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
  await page.screenshot({ path: join(SHOTS, `${name}.png`), fullPage: true })
}

test.describe('Agent einsetzen (Auftrag 79)', () => {
  test.setTimeout(120_000)

  test('the steps with the commands for this Planer, no more «folgt»', async ({ page }) => {
    await signIn(page)
    await page.goto('/admin/agents?tab=launch')
    const origin = new URL(page.url()).origin

    await expect(page.locator('.launch-command code').first()).toHaveText(`npm i -g ${origin}/cli/mollo-planer.tgz`)
    await expect(page.locator('.launch-command code', { hasText: `mollo-planer login ${origin}` })).toHaveCount(1)
    await expect(page.getByText('Der Startbefehl folgt mit der nächsten Version.')).toHaveCount(0)
    await shot(page, 'de-agent-einsetzen')

    await page.setViewportSize({ width: 390, height: 844 })
    await shot(page, 'de-schmal-390-agent-einsetzen')
  })
})
