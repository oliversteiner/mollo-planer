import { mkdirSync } from 'node:fs'
import { tmpdir } from 'node:os'
import { join } from 'node:path'
import type { Page } from '@playwright/test'
import { expect, test } from '@playwright/test'
import { openAdmin } from './support/helpers'

/**
 * From the app to the step that explains a function, and the event that an action is done (Auftrag 94). Screenshots (R1) go
 * to SCREENSHOTS_DIR, never into the repository.
 */
const SHOTS = process.env.SCREENSHOTS_DIR ?? join(tmpdir(), 'mollo-planer-help-anchor')

async function shot(page: Page, name: string): Promise<void> {
  mkdirSync(SHOTS, { recursive: true })
  await page.addStyleTag({ content: '#nuxt-devtools-anchor { display: none !important; }' })
  await page.waitForTimeout(400)
  await page.screenshot({ path: join(SHOTS, `${name}.png`) })
}

/** The step has the focus and is in view, between the header and the bar at the bottom. */
async function expectAtStep(page: Page, anchor: string, text: RegExp): Promise<void> {
  const step = page.locator('.help-step, section').filter({ has: page.locator(`[id="${anchor}"]`) }).last()

  await expect(step).toContainText(text)
  await expect(step).toBeFocused()
  await expect.poll(async () => {
    const top = (await step.boundingBox())!.y
    const header = (await page.locator('.app-topbar').boundingBox())!
    const bar = (await page.locator('.help-nav').boundingBox())!

    return top >= header.y + header.height && top < bar.y - 40 ? 'in view' : `${anchor}: ${top}, header ${header.y + header.height}, bar ${bar.y}`
  }).toBe('in view')
}

test('the link of a page leads to the step of its function, in German and English', async ({ browser }) => {
  test.setTimeout(90_000)
  const { page } = await openAdmin(browser)

  for (const [language, step] of [['de', /Agent einsetzen/], ['en', /Launch|Use|Start|Deploy/]] as const) {
    if (language === 'en') {
      await page.context().addCookies([{ name: 'locale', value: 'en', url: new URL(page.url()).origin }])
    }
    await page.goto('/admin/agents?tab=launch')
    const link = page.locator('a[href="/help/agenten#agent-start"]')
    await expect(link).toBeVisible()
    await shot(page, `${language}-1-seite`)
    await link.click()
    await expect(page).toHaveURL(/\/help\/agenten#agent-start$/)
    await expect(page.locator('html')).toHaveAttribute('lang', new RegExp(`^${language}`))
    await expectAtStep(page, 'agent-start', step)
    await shot(page, `${language}-2-abschnitt`)
  }

  // Opened directly (a link from outside, a reload), and to a section instead of a step.
  await page.goto('/help/task-anlegen#task-move')
  await expectAtStep(page, 'task-move', /status/i)
  await page.goto('/help/agenten#agent-deactivate')
  await expectAtStep(page, 'agent-deactivate', /Good to know/)
})

test('an action reports that it is done after the answer, with the id of its button', async ({ browser }) => {
  const { page } = await openAdmin(browser)
  await page.goto('/ideas')
  await page.evaluate(() => {
    const done: string[] = []
    Object.assign(window, { helpEvents: done })
    window.addEventListener('help:done', event => done.push((event as CustomEvent<{ id: string }>).detail.id))
  })
  const events = () => page.evaluate(() => (window as unknown as { helpEvents: string[] }).helpEvents)

  await page.locator('[data-help="idea.create"]').click()
  await page.locator('wa-dialog[open] wa-input').first().locator('input').fill('E2E Hilfe-Anker')
  expect(await events()).toEqual([])
  await page.locator('wa-dialog[open]').getByRole('button', { name: 'Speichern' }).click()
  await expect.poll(events).toEqual(['idea.create'])
})
