import type { Page } from '@playwright/test'
import { expect, test } from '@playwright/test'
import { openAdmin, resetThrottles, unexpected, watch } from './support/helpers'

/**
 * The icons of the installation (Auftrag 160): Font Awesome Free is what every build has, Font Awesome Pro is switched on in
 * the settings when its files are on the server. The Pro files here are made up (a square), never real ones.
 */

const DUMMY = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 640 640"><path opacity=".4" d="M64 64h512v512H64z"/><path d="M160 160h320v320H160z"/></svg>'

/** The Pro folder of the server: there with made-up icons, or missing. */
async function proFolder(page: Page, there: boolean): Promise<void> {
  await page.context().unroute('**/icons-pro/**')
  await page.context().route('**/icons-pro/**', async (route) => {
    const path = new URL(route.request().url()).pathname
    const version = /\/icons-pro\/([^/]+)\//.exec(path)![1]

    if (!there) {
      await route.fulfill({ status: 404, body: '' })
    } else if (path.endsWith('/catalog.json')) {
      await route.fulfill({ json: { version, icons: [['rocket', 'Rocket', 'launch'], ['made-up', 'Made up', '']] } })
    } else {
      await route.fulfill({ contentType: 'image/svg+xml', body: DUMMY })
    }
  })
}

/** Every answer to an icon that is no SVG: the replacement icon would show there. */
function watchIcons(page: Page) {
  const asked = { free: 0, pro: 0 }
  const missing: string[] = []
  page.on('response', (response) => {
    const path = new URL(response.url()).pathname

    if (!/^\/icons(-pro)?\/.*\.svg$/.test(path)) {
      return
    }
    asked[path.startsWith('/icons-pro/') ? 'pro' : 'free']++
    if (!response.ok() || !(response.headers()['content-type'] ?? '').includes('svg')) {
      missing.push(path)
    }
  })

  return { asked, missing }
}

const settingsSelect = (page: Page) => page.locator('wa-select', { hasText: 'Font Awesome Free' })

async function chooseIcons(page: Page, option: string): Promise<void> {
  await settingsSelect(page).click({ timeout: 15_000 })
  await page.locator('wa-option', { hasText: option }).click({ timeout: 5000 })
  await expect(page.getByText('Symbole gespeichert').first()).toBeVisible()
}

async function projectId(page: Page): Promise<string> {
  await page.goto('/projects')
  await page.getByRole('link', { name: 'E2E Zeitachse' }).first().click()
  await page.waitForURL(/\/projects\/\d+/)

  return /\/projects\/(\d+)/.exec(page.url())![1]!
}

test('with Free every icon of the main pages exists', async ({ browser }) => {
  test.setTimeout(120_000)
  const { page, context } = await openAdmin(browser)
  await proFolder(page, false)
  const icons = watchIcons(page)
  const id = await projectId(page)

  // Many pages in a short time: more requests than the limit per minute allows a person.
  for (const path of ['/', `/projects/${id}`, `/projects/${id}/todos`, `/projects/${id}/kanban`, `/projects/${id}/documents`, `/projects/${id}/trash`, `/projects/${id}/settings`, '/my-tasks', '/profile', '/assistant', '/admin/users', '/admin/settings']) {
    resetThrottles()
    await page.goto(path)
    await expect(page.locator('h1').first()).toBeVisible()
    await page.waitForLoadState('networkidle')
  }

  expect(icons.missing).toEqual([])
  expect(icons.asked.free).toBeGreaterThan(30)
  expect(icons.asked.pro).toBe(0)
  await context.close()
})

test('an admin switches to Pro for everybody, and without the files the app shows Free and says so', async ({ browser, page: guest }) => {
  test.setTimeout(120_000)
  const { page, context, watched } = await openAdmin(browser)
  const icons = watchIcons(page)

  resetThrottles()

  // Without the folder Pro cannot be chosen, and the page says why.
  await proFolder(page, false)
  await page.goto('/admin/settings')
  await expect(page.getByText('Die Pro-Symbole sind auf diesem Server nicht abgelegt.')).toBeVisible()
  await settingsSelect(page).click()
  await expect(page.locator('wa-option', { hasText: 'Font Awesome Pro' })).toHaveAttribute('aria-disabled', 'true')
  await page.keyboard.press('Escape')

  try {
    // With the folder: the icons change without a reload.
    await proFolder(page, true)
    await page.reload()
    await expect(page.getByText('Die Pro-Symbole sind auf diesem Server nicht abgelegt.')).toBeHidden()
    await expect(settingsSelect(page)).toBeVisible()
    expect(icons.asked.pro).toBe(0)
    await chooseIcons(page, 'Font Awesome Pro')
    await expect.poll(() => icons.asked.pro).toBeGreaterThan(5)

    // Somebody who is not logged in gets them too, and after a reload from the first icon on.
    await proFolder(guest, true)
    const guestIcons = watchIcons(guest)
    const guestWatched = watch(guest)
    await guest.goto('/login')
    await expect.poll(() => guestIcons.asked.pro).toBeGreaterThan(0)
    guestIcons.asked.free = 0
    await guest.reload()
    await guest.waitForLoadState('networkidle')
    expect(guestIcons.asked.free).toBe(0)
    expect(unexpected(guestWatched, [/401/])).toEqual([])

    // The folder is gone: Free, and a warning in the settings.
    await proFolder(page, false)
    await page.evaluate(() => localStorage.removeItem('icon-set-checked'))
    await page.reload()
    await expect(page.getByText('Die Pro-Symbole fehlen auf diesem Server. Die App zeigt die freien Symbole.')).toBeVisible()
    await expect.poll(() => page.evaluate(() => localStorage.getItem('icon-set'))).toBe('free')
  } finally {
    // The other tests share this database.
    resetThrottles()
    await page.goto('/admin/settings')
    await chooseIcons(page, 'Font Awesome Free')
  }

  expect(unexpected(watched, [/404.*icons-pro/])).toEqual([])
  await context.close()
})
