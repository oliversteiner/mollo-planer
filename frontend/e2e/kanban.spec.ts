import { mkdirSync } from 'node:fs'
import { join } from 'node:path'
import { expect, test } from '@playwright/test'
import type { BrowserContext, Locator, Page } from '@playwright/test'
import { enterCode, freshTotp, login, PASSWORD, resetThrottles, TOTP_SECRET } from './support/helpers'
import { largeProject, query, smallProject } from './support/kanban'

/**
 * The board of a large project in the real interface (Auftrag 144, docs/ux-kanban.md): 745 tasks in 43 milestones.
 * Pictures (rule R1) go to next-work/abnahme/144 of the main working copy, never into Git.
 */
const SCREENSHOT_DIR = process.env.SCREENSHOTS_DIR ?? join(process.cwd(), '..', 'next-work', 'abnahme', '144')

let context: BrowserContext
let page: Page
let large: string

async function screenshot(name: string): Promise<void> {
  mkdirSync(SCREENSHOT_DIR, { recursive: true })
  await page.addStyleTag({ content: '#nuxt-devtools-anchor { display: none !important; }' })
  await page.waitForTimeout(400)
  await page.screenshot({ path: join(SCREENSHOT_DIR, `${name}.png`) })
}

const column = (status: string) => page.locator(`[data-kanban-column="${status}"]`)
const cards = (status: string) => column(status).locator('.task-card')
const titles = (list: Locator) => list.locator('.task-card-title').allInnerTexts()
const line = () => page.locator('.kanban-line')
const card = (title: string) => page.locator('.task-card', { has: page.getByRole('button', { name: title, exact: true }) })
/** Where the task is in the database: status and place. */
const stored = (title: string) => query(`App\\Models\\Task::where('project_id', ${large})->where('title', '${title}')->get()->map(fn ($t) => $t->status->value)`)[0]

async function open(path = ''): Promise<void> {
  await page.goto(`/projects/${large}/kanban${path}`)
  await expect(page.locator('.kanban-board .task-card').first()).toBeVisible()
}

async function choose(field: 'scope' | 'person' | 'label', option: string): Promise<void> {
  await page.locator(`wa-select.kanban-${field}`).click()
  await page.locator(`wa-select.kanban-${field} wa-option`, { hasText: option }).first().click()
}

async function fromMenu(title: string, entry: string): Promise<void> {
  await card(title).locator('wa-dropdown > wa-button').click()
  await card(title).locator('wa-dropdown-item', { hasText: entry }).click()
}

/** Drags in small steps, like a hand; `at` is the height in the target (0 top, 1 bottom). */
async function drag(from: Locator, to: Locator, at = 0.5, drop = true): Promise<void> {
  await from.scrollIntoViewIfNeeded()
  const start = (await from.boundingBox())!
  await page.mouse.move(start.x + start.width / 2, start.y + 12)
  await page.mouse.down()
  await page.mouse.move(start.x + start.width / 2 + 8, start.y + 20, { steps: 4 })
  const end = (await to.boundingBox())!
  await page.mouse.move(end.x + end.width / 2, end.y + end.height * at, { steps: 12 })
  await page.waitForTimeout(120)

  if (drop) {
    await page.mouse.up()
  }
}

test.beforeAll(async ({ browser }) => {
  test.setTimeout(240_000)
  large = largeProject()
  context = await browser.newContext({ locale: 'de-CH', viewport: { width: 1440, height: 1000 } })
  page = await context.newPage()
  resetThrottles()
  await login(page, 'admin@e2e.test', PASSWORD)
  await enterCode(page, await freshTotp(TOTP_SECRET))
  await expect(page).toHaveURL(/\/$/)
})

test.beforeEach(async () => {
  resetThrottles()
  await page.setViewportSize({ width: 1440, height: 1000 })
  await page.evaluate(() => localStorage.clear())
})

test.afterAll(async () => {
  await context.close()
})

test('the board shows what is not released, with the real numbers and a limit', async () => {
  await open()

  await expect(line()).toContainText('405 Tasks aus 17 nicht veröffentlichten Milestones.')
  await expect(column('OPEN').locator('.kanban-column-count')).toContainText('132')
  await expect(column('DONE').locator('.kanban-column-count')).toContainText('172')
  await expect(cards('DONE')).toHaveCount(20)

  // The task finished last is on top.
  const newest = query(`App\\Models\\Task::where('project_id', ${large})->where('status', 'done')->orderByDesc('done_at')->limit(20)->pluck('title')`)
  expect(await titles(column('DONE'))).toEqual(newest)
})

test('«Ältere anzeigen» loads 20 more and the focus goes to the first new card', async () => {
  await open()
  await column('DONE').getByRole('button', { name: 'Ältere anzeigen (152)' }).click()

  await expect(cards('DONE')).toHaveCount(40)
  await expect(column('DONE').getByRole('button', { name: 'Ältere anzeigen (132)' })).toBeVisible()
  await expect(cards('DONE').nth(20).locator('.task-card-title')).toBeFocused()
  await expect(page.locator('.kanban [aria-live="polite"]')).toHaveText('20 weitere Tasks geladen.')
  await screenshot('de-hell-erledigt-aeltere')

  // A reload of the project (an own change here) keeps what is loaded.
  const [newest] = await titles(column('DONE'))
  await fromMenu(newest!, 'Verschieben nach «Review»')
  await expect(column('REVIEW').locator('.kanban-column-count')).toContainText('15')
  await expect(cards('DONE')).toHaveCount(40)
})

test('loading more fails: the message stands at the button, and trying again works', async () => {
  await open()
  await page.route('**/api', route => route.request().postDataJSON()?.operationName === 'KanbanBoard' ? route.abort() : route.fallback())
  await column('DONE').getByRole('button', { name: /Ältere anzeigen/ }).click()
  await expect(column('DONE').getByText('Diese Tasks konnten nicht geladen werden.')).toBeVisible()
  await expect(cards('DONE')).toHaveCount(20)

  await page.unroute('**/api')
  await column('DONE').getByRole('button', { name: 'Erneut versuchen' }).click()
  await expect(cards('DONE')).toHaveCount(40)
})

test('the scope: all, one milestone, address and memory', async () => {
  await open()
  await choose('scope', 'Alle Milestones')
  await expect(line()).toContainText('745 Tasks aus 43 Milestones.')
  await expect(page).toHaveURL(/milestones=all/)

  // Remembered for this project, and back in the address.
  await open()
  await expect(line()).toContainText('745 Tasks aus 43 Milestones.')
  await expect(page).toHaveURL(/milestones=all/)

  await choose('scope', 'Backlog')
  await expect(line()).toContainText('aus «Backlog».')

  // The address wins and is not remembered.
  await open('?milestones=all')
  await expect(line()).toContainText('745 Tasks')
  await open()
  await expect(line()).toContainText('aus «Backlog».')

  // An id that does not exist gives the default.
  await page.evaluate(id => localStorage.setItem(`mollo.kanban.${id}.scope`, '999999'), large)
  await open()
  await expect(line()).toContainText('405 Tasks')
})

test('dragging with a filter: the card lands between the visible ones, the hidden ones keep their order', async () => {
  await open()
  await choose('label', 'Fehler')
  await expect(line()).toContainText(/Gefiltert nach «Fehler»: \d+ von 405 Tasks aus 17/)
  await screenshot('de-hell-filter-fehler')

  const before = query(`App\\Models\\Task::where('project_id', ${large})->where('status', 'open')->orderBy('board_position')->pluck('title')`)
  const [first, second, third] = await titles(column('OPEN'))
  await drag(card(third!), card(first!), 0.9)

  await expect.poll(() => titles(column('OPEN')).then(list => list.slice(0, 3))).toEqual([first, third, second])
  const expected = before.filter(title => title !== third)
  expected.splice(expected.indexOf(first!) + 1, 0, third!)
  await expect.poll(() => query(`App\\Models\\Task::where('project_id', ${large})->where('status', 'open')->orderBy('board_position')->pluck('title')`)).toEqual(expected)

  await page.getByRole('button', { name: 'Filter zurücksetzen' }).click()
  await expect(line()).toContainText('405 Tasks aus 17')
})

test('dragging into «Erledigt» puts the card on top; within «Erledigt» a hint says why nothing moves', async () => {
  await open()
  const [moving] = await titles(column('REVIEW'))
  await drag(card(moving!), cards('DONE').nth(1))
  await expect.poll(() => titles(column('DONE')).then(list => list[0])).toBe(moving)
  await expect.poll(() => stored(moving!)).toBe('done')

  await expect(cards('DONE')).toHaveCount(20)
  const order = await titles(column('DONE'))
  await drag(cards('DONE').nth(0), cards('DONE').nth(2), 0.5, false)
  await expect(column('DONE').getByText('Hier gilt das Datum: Neueste zuerst.')).toBeVisible()
  await screenshot('de-hell-ziehen-in-erledigt')
  await page.mouse.up()
  await expect(column('DONE').getByText('Hier gilt das Datum: Neueste zuerst.')).toHaveCount(0)
  expect(await titles(column('DONE'))).toEqual(order)
})

test('?task= opens the details of a task outside the scope', async () => {
  const [id, title] = query(`App\\Models\\Task::where('project_id', ${large})->orderBy('id')->limit(1)->get()->flatMap(fn ($t) => [$t->id, $t->title])`)
  await open(`?task=${id}`)
  await expect(page.locator('wa-drawer.task-drawer[open]')).toContainText(title!)
})

test('a small project has no choice of milestones', async () => {
  const small = smallProject()
  await page.goto(`/projects/${small}/kanban`)
  await expect(cards('OPEN')).toHaveCount(3)
  await expect(page.locator('.kanban-scope')).toHaveCount(0)
  await expect(page.locator('.kanban-person')).toHaveCount(0)
  await expect(line()).toContainText('3 Tasks aus 1 Milestone.')
  await screenshot('de-hell-kleines-projekt')
})

// ─── Closing columns (part D) ───

const tab = (status: string) => page.locator(`[data-kanban-tab="${status}"]`)
const closeButton = (status: string) => column(status).locator('.kanban-column-close')
const STATUSES = ['IDEA', 'PLANNED', 'OPEN', 'IN_PROGRESS', 'REVIEW', 'DONE']

async function withClosed(closed: string[], path = ''): Promise<void> {
  resetThrottles()
  await page.evaluate(list => localStorage.setItem('mollo.kanban.closedColumns', JSON.stringify(list)), closed)
  await page.goto(`/projects/${large}/kanban${path}`)
  await expect(page.locator('.kanban-column')).toHaveCount(6 - closed.length)
  await expect(page.locator('.kanban-column-count').first()).toBeVisible()
}

test('closing and opening a column with the keyboard: tab, focus, memory, never the last one', async () => {
  await open()
  await expect(tab('IDEA')).toHaveAccessibleName('Spalte «Idee» öffnen, 73 Tasks')
  await expect(tab('PLANNED')).toHaveAccessibleName('Spalte «Geplant» öffnen, 14 Tasks')
  await expect(closeButton('REVIEW')).toHaveAttribute('aria-label', 'Spalte «Review» schliessen')

  await closeButton('REVIEW').focus()
  await page.keyboard.press('Enter')
  await expect(tab('REVIEW')).toBeFocused()
  await expect(column('REVIEW')).toHaveCount(0)
  // Order as on the board, whatever was closed first.
  expect(await page.locator('[data-kanban-tab]').evaluateAll(list => list.map(one => (one as HTMLElement).dataset.kanbanTab))).toEqual(['IDEA', 'PLANNED', 'REVIEW'])

  await open()
  await expect(tab('REVIEW')).toBeVisible()
  await tab('REVIEW').focus()
  await page.keyboard.press('Space')
  await expect(closeButton('REVIEW')).toBeFocused()
  await expect(cards('REVIEW').first()).toBeVisible()

  for (const status of ['OPEN', 'IN_PROGRESS', 'REVIEW']) {
    await closeButton(status).click()
  }
  await expect(page.locator('.kanban-column')).toHaveCount(1)
  await expect(page.locator('.kanban-column-close')).toHaveCount(0)
})

test('who had ideas switched on starts with all columns; ?ideas=1 opens the ideas', async () => {
  await page.evaluate(() => localStorage.setItem('mollo.kanban.showIdeas', '1'))
  await open()
  await expect(page.locator('.kanban-column')).toHaveCount(6)

  await page.evaluate(() => localStorage.clear())
  await open('?ideas=1')
  await expect(cards('IDEA').first()).toBeVisible()
  await expect(tab('PLANNED')).toBeVisible()
})

test('a card dropped on a tab goes into the closed column; «Zeigen» opens it and gives the card the focus', async () => {
  await open()
  const [moving] = await titles(column('OPEN'))
  await drag(card(moving!), tab('PLANNED'), 0.1, false)
  await expect(tab('PLANNED')).toHaveAttribute('data-over', '')
  await screenshot('de-hell-ziehen-auf-reiter')
  await page.mouse.up()

  await expect.poll(() => stored(moving!)).toBe('planned')
  await expect(tab('PLANNED')).toHaveAccessibleName('Spalte «Geplant» öffnen, 15 Tasks')
  await expect(page.getByText(`«${moving}» ist jetzt in «Geplant».`).first()).toBeVisible()
  await screenshot('de-hell-meldung-zeigen')
  await page.getByRole('button', { name: 'Zeigen', exact: true }).click()
  await expect(card(moving!).locator('.task-card-title')).toBeFocused()
})

test('the head of a column stays below the header of the app while scrolling, also the text of a tab', async () => {
  await open()
  await page.evaluate(() => window.scrollTo(0, 1500))
  await expect(column('OPEN').locator('.kanban-column-head')).toHaveAttribute('data-stuck', '')
  const places = await page.evaluate(() => ({
    header: getComputedStyle(document.querySelector('.kanban')!).getPropertyValue('--kanban-sticky-top'),
    head: document.querySelector('[data-kanban-column="OPEN"] .kanban-column-head')!.getBoundingClientRect().top,
    tab: document.querySelector('[data-kanban-tab="IDEA"] .kanban-tab-content')!.getBoundingClientRect().top,
    bar: document.querySelector('wa-page')!.shadowRoot!.querySelector('[part~="header"]')!.getBoundingClientRect().bottom
  }))
  expect(Math.abs(places.head - places.bar)).toBeLessThanOrEqual(1)
  expect(places.tab).toBeGreaterThanOrEqual(places.bar)
  expect(places.tab).toBeLessThan(places.bar + 30)
  await screenshot('de-hell-kopf-steht')
})

test('one to six open columns fit at every width, light and dark, German and English', async () => {
  test.setTimeout(180_000)
  await page.evaluate(() => localStorage.clear())

  for (const [width, height] of [[1440, 1000], [820, 1100], [390, 844]] as const) {
    await page.setViewportSize({ width, height })
    await withClosed([])
    for (let closed = 0; closed < 6; closed++) {
      if (closed > 0) {
        await closeButton(STATUSES[closed - 1]!).click()
      }
      await expect(page.locator('.kanban-column')).toHaveCount(6 - closed)
      const overflow = await page.evaluate(() => {
        const root = document.scrollingElement!
        const inside = [...document.querySelectorAll<HTMLElement>('.kanban-column-head, .task-card')].filter(one => one.scrollWidth > one.clientWidth + 1)

        return { page: root.scrollWidth - root.clientWidth, inside: inside.map(one => one.textContent?.trim().slice(0, 40)) }
      })
      expect(overflow, `${width} px, ${6 - closed} columns`).toEqual({ page: 0, inside: [] })
    }
  }

  for (const scheme of ['light', 'dark'] as const) {
    await page.emulateMedia({ colorScheme: scheme })
    for (const width of [1440, 820, 390]) {
      await page.setViewportSize({ width, height: width === 390 ? 844 : 1000 })
      await withClosed(['IDEA', 'PLANNED'])
      await screenshot(`de-${scheme === 'light' ? 'hell' : 'dunkel'}-brett-${width}`)
    }
    await page.setViewportSize({ width: 1440, height: 1000 })
    await withClosed([])
    await screenshot(`de-${scheme === 'light' ? 'hell' : 'dunkel'}-sechs-spalten-1440`)
  }
  await page.emulateMedia({ colorScheme: 'light' })
})

// ─── Person, coloured filters, messages (part E) ───

const field = (name: string) => page.locator(`wa-select.kanban-${name}`)
/** The relation of two colours of the page as WCAG counts it; the page resolves them, also color-mix. */
async function contrasts(name: string): Promise<{ edge: number, text: number, line: number }> {
  return page.evaluate((selector) => {
    const pixel = (color: string): number[] => {
      const canvas = document.createElement('canvas')
      canvas.width = canvas.height = 1
      const context = canvas.getContext('2d')!
      context.fillStyle = color
      context.fillRect(0, 0, 1, 1)

      return [...context.getImageData(0, 0, 1, 1).data]
    }
    const luminance = (color: string) => {
      const [r, g, b] = pixel(color).slice(0, 3).map((value) => {
        const part = value / 255

        return part <= 0.04045 ? part / 12.92 : ((part + 0.055) / 1.055) ** 2.4
      })

      return 0.2126 * r! + 0.7152 * g! + 0.0722 * b!
    }
    const ratio = (a: string, b: string) => {
      const [high, low] = [luminance(a), luminance(b)].sort((x, y) => y - x)

      return Math.round(((high! + 0.05) / (low! + 0.05)) * 10) / 10
    }
    let behind: Element | null = document.querySelector('.kanban')
    while (behind && pixel(getComputedStyle(behind).backgroundColor)[3] === 0) {
      behind = behind.parentElement
    }
    const ground = getComputedStyle(behind ?? document.body).backgroundColor
    const box = getComputedStyle(document.querySelector(selector)!.shadowRoot!.querySelector('[part~="combobox"]')!)

    return { edge: ratio(box.borderTopColor, ground), text: ratio(box.color, box.backgroundColor), line: ratio(getComputedStyle(document.querySelector('.kanban-line')!).color, ground) }
  }, `wa-select.kanban-${name}`)
}

test('person and label together: address, reload, not remembered, reset', async () => {
  await open()
  await expect(field('person')).not.toHaveAttribute('data-accent', '')
  await choose('person', 'Bot Beispiel')
  await expect(line()).toContainText('Gefiltert nach «Bot Beispiel»:')
  await choose('label', 'Fehler')
  await expect(line()).toContainText(/Gefiltert nach «Bot Beispiel», «Fehler»: \d+ von 405 Tasks aus 17/)
  await expect(page).toHaveURL(/person=\d+/)
  await expect(page).toHaveURL(/label=\d+/)
  await expect(field('person')).toHaveAttribute('data-accent', '')
  await expect(field('label').locator('> .form-select-dot')).toBeVisible()
  await screenshot('de-hell-person-und-label')

  const shown = Number((await line().innerText()).match(/: (\d+) von/)![1])
  const [expected] = query(`[App\\Models\\Task::where('project_id', ${large})->whereHas('assignee', fn ($q) => $q->where('name', 'Bot Beispiel'))->whereHas('labels', fn ($q) => $q->where('key', 'bug'))->whereHas('todo.milestone', fn ($q) => $q->whereNull('release_status')->orWhere('release_status', '!=', 'released'))->count()]`)
  expect(shown).toBe(Number(expected))

  await page.reload()
  await expect(line()).toContainText('Gefiltert nach «Bot Beispiel», «Fehler»')
  await field('label').click()
  await expect(field('label').locator('wa-option .form-select-dot')).toHaveCount(4)
  await screenshot('de-hell-label-liste')
  await page.keyboard.press('Escape')
  await field('person').click()
  await expect(field('person').locator('wa-option', { hasText: 'Bot Beispiel' }).locator('wa-badge')).toBeVisible()
  await screenshot('de-hell-person-liste')
  await page.keyboard.press('Escape')

  await page.getByRole('button', { name: 'Filter zurücksetzen' }).click()
  await expect(line()).toContainText('405 Tasks aus 17')
  await expect(page).not.toHaveURL(/person|label/)

  await choose('person', 'Nicht zugewiesen')
  await expect(line()).toContainText('Gefiltert nach «Nicht zugewiesen»')
  await expect(page.locator('.kanban-board .task-card wa-avatar')).toHaveCount(0)
  await open()
  await expect(line()).toContainText('405 Tasks aus 17')
  // What does not exist is no filter.
  await open('?person=999999&label=999999')
  await expect(line()).toContainText('405 Tasks aus 17')
})

test('the coloured fields and the line of text have enough contrast, light and dark', async () => {
  for (const scheme of ['light', 'dark'] as const) {
    await page.emulateMedia({ colorScheme: scheme })
    const labels = query(`App\\Models\\Label::where('project_id', ${large})->pluck('id')`)

    for (const id of labels) {
      resetThrottles()
      await page.goto(`/projects/${large}/kanban?person=me&label=${id}`)
      await expect(line()).toContainText('Gefiltert nach')
      for (const name of ['person', 'label']) {
        const measured = await contrasts(name)
        console.log(scheme, name, id, JSON.stringify(measured))
        expect(measured.edge).toBeGreaterThanOrEqual(3)
        expect(measured.text).toBeGreaterThanOrEqual(4.5)
        expect(measured.line).toBeGreaterThanOrEqual(4.5)
      }
    }
    await screenshot(`de-${scheme === 'light' ? 'hell' : 'dunkel'}-filter-aktiv`)
  }
  await page.emulateMedia({ colorScheme: 'light' })
})

test('changed so that the filter no longer matches: a message, and «Zeigen» brings the card back', async () => {
  await open('?person=me')
  await expect(line()).toContainText('Gefiltert nach «Meine Tasks»')
  const [title] = await titles(column('OPEN'))
  await card(title!).locator('.task-card-title').click()
  const drawer = page.locator('wa-drawer.task-drawer[open]')
  await expect(drawer.locator('wa-combobox').first()).toBeVisible()
  await drawer.locator('wa-combobox').first().click()
  await drawer.locator('wa-option', { hasText: 'Mia Muster' }).click()
  await expect(card(title!)).toHaveCount(0)
  await page.keyboard.press('Escape')

  await expect(page.getByText(`«${title}» ist nicht mehr in diesem Filter.`).first()).toBeVisible()
  await screenshot('de-hell-meldung-filter')
  await page.getByRole('button', { name: 'Zeigen', exact: true }).click()
  await expect(line()).toContainText('405 Tasks aus 17')
  await expect(card(title!).locator('.task-card-title')).toBeFocused()
})

test('a new task the filter hides says so, and «Zeigen» opens its details', async () => {
  await open('?person=none')
  await choose('label', 'Fehler')
  await page.getByRole('button', { name: 'Task anlegen' }).click()
  await page.locator('#task-form wa-input').first().locator('input').fill('Neue Aufgabe ohne Label')
  await page.locator('wa-dialog[open]').getByRole('button', { name: 'Speichern' }).click()

  await expect(page.getByText('Task «Neue Aufgabe ohne Label» angelegt.').first()).toBeVisible()
  await page.getByRole('button', { name: 'Zeigen', exact: true }).click()
  await expect(page.locator('wa-drawer.task-drawer[open]')).toContainText('Neue Aufgabe ohne Label')
})

test('a new task in a released todo is refused, and the reason stands at the todo', async () => {
  await open()
  await page.getByRole('button', { name: 'Task anlegen' }).click()
  await page.locator('#task-form wa-select').first().click()
  await page.locator('#task-form wa-select wa-option').first().click()
  await page.locator('#task-form wa-input').first().locator('input').fill('Zu spät')
  await page.locator('wa-dialog[open]').getByRole('button', { name: 'Speichern' }).click()
  await expect(page.locator('#task-form [data-form-error]').first()).toContainText('veröffentlichten Version')
})

test('calm view: no controls, and the line of text only while something is left out', async () => {
  await open()
  await page.locator('html').evaluate(root => root.setAttribute('data-view', 'calm'))
  await expect(page.locator('.kanban-controls')).toBeHidden()
  await expect(line()).toBeHidden()

  await open('?person=me')
  await page.locator('html').evaluate(root => root.setAttribute('data-view', 'calm'))
  await expect(line()).toBeVisible()
  await expect(page.getByRole('button', { name: 'Filter zurücksetzen' })).toBeVisible()
  await screenshot('de-ruhig-filter')
})
