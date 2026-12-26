import { mkdirSync } from 'node:fs'
import { join } from 'node:path'
import { expect, test } from '@playwright/test'
import type { Page, Route } from '@playwright/test'
import { artisan, enterCode, freshTotp, login, PASSWORD, resetThrottles, TOTP_SECRET } from './support/helpers'

/**
 * The assistant with its three inputs (Auftrag 121 B): project, target and text; an entry from a project survives a
 * reload (A-15); after an answer the focus is on its first button (G3); the saved draft of an idea is in the preview at
 * once (C5a). The tests have no Claude: only the answer of draftPlan is made up here, everything else (the project
 * list, the dry run of the import, the idea) comes from the backend of the tests. Screenshots for the review (rule
 * R1) go to next-work/abnahme/121 of the main working copy, never into Git.
 */
const SCREENSHOT_DIR = process.env.SCREENSHOTS_DIR ?? join(process.cwd(), '..', 'next-work', 'abnahme', '121')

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

/** A project of the admin of the tests with one milestone; its id and the id of the milestone. */
function project(name: string): { id: string, milestone: string } {
  const out = artisan('tinker', `--execute=${[
    `$admin = App\\Models\\User::where("email", "admin@e2e.test")->first();`,
    `$project = App\\Models\\Project::factory()->withMember($admin, App\\Enums\\ProjectRole::OWNER)->create(["name" => "${name}"]);`,
    `$milestone = App\\Models\\Milestone::factory()->for($project)->create(["title" => "Vorbereitung"]);`,
    `echo $project->id . " " . $milestone->id;`
  ].join(' ')}`).trim().split(/\s+/)

  return { id: out.at(-2)!, milestone: out.at(-1)! }
}

/** Answers draftPlan as Claude would (a plan and two buttons); counts the calls. */
async function fakeClaude(page: Page, milestone: string, assignee: string | null = null, newLabel: { key: string, de: string, en: string } | null = null): Promise<{ calls: number }> {
  const counter = { calls: 0 }
  const labels = newLabel ? [{ key: newLabel.key, names: { de: newLabel.de, en: newLabel.en }, color: 'blue' }] : []
  const plan = JSON.stringify({ format: 'planer-v2', excerpt: true, project: newLabel ? { labels } : {}, milestones: [{ id: `m-${milestone}`, title: 'Vorbereitung', todos: [{ id: 't-new-1', title: 'Fotowand aufbauen', tasks: [{ id: 'k-new-1', title: 'Stoff besorgen', status: 'planned', ...(newLabel ? { labels: [newLabel.key] } : {}), ...(assignee ? { assigneeEmail: assignee } : {}) }, { id: 'k-new-2', title: 'Rahmen bauen', status: 'planned' }] }] }] })

  await page.route('**/api', async (route: Route) => {
    const body = route.request().postDataJSON() as { operationName?: string, variables?: Record<string, unknown> } | null

    if (body?.operationName !== 'DraftPlan') {
      return route.fallback()
    }

    counter.calls++
    const { importPlan } = await (await page.request.post(route.request().url(), {
      headers: route.request().headers(),
      data: { query: 'mutation ($p: ID, $d: String!) { importPlan(projectId: $p, document: $d, mode: PARTIAL, dryRun: true, appendOnly: true) { ok dryRun projectId changes { kind path id fields title } errors { path kind message } warnings { path email message } } }', variables: { p: body.variables?.projectId ?? null, d: plan } }
    })).json().then((json: { data: { importPlan: unknown } }) => json.data)

    await route.fulfill({
      json: {
        data: {
          draftPlan: {
            reply: 'Ich habe das ToDo «Fotowand aufbauen» im Milestone «Vorbereitung» geplant. Passt das, oder soll es ein neuer Milestone werden?',
            plan,
            projectId: body.variables?.projectId ?? null,
            templateId: null,
            hints: [],
            newLabels: newLabel ? [{ key: newLabel.key, name: newLabel.de, category: null, color: 'blue' }] : [],
            choices: [
              { kind: 'MILESTONE', label: 'Vorbereitung', detail: null, value: `m-${milestone}`, recommended: true },
              { kind: 'NEW_MILESTONE', label: 'Neuer Milestone', detail: null, value: null, recommended: false }
            ],
            preview: importPlan
          }
        }
      }
    })
  })

  return counter
}

test.describe('assistant inputs', () => {
  test('entry from a project: project set, address cleaned, focus on the answer, a reload keeps the chat', async ({ page }) => {
    const name = `Sommerfest ${Date.now().toString(36)}`
    const { id, milestone } = project(name)

    await signIn(page)
    await fakeClaude(page, milestone)
    await page.goto(`/assistant?project=${id}`)

    const projectField = page.locator('[data-testid="assistant-project"]')

    await expect(page).toHaveURL(/\/assistant$/)
    await expect(projectField).toHaveJSProperty('value', id)
    await expect(projectField).toContainText(name)
    await expect(page.locator('[data-testid="assistant-target"]')).toHaveJSProperty('value', '')
    await screenshot(page, 'de-assistent-drei-eingaben')

    await page.locator('wa-textarea textarea').fill('Eine Fotowand für das Fest')
    await page.getByRole('button', { name: 'Senden' }).click()

    const first = page.locator('.chat-choices wa-button').first()

    await expect(first).toBeFocused()
    await expect(page.getByText('Fotowand aufbauen').first()).toBeVisible()
    await expect(page.getByText('Rahmen bauen')).toBeVisible()
    await expect(projectField).toHaveJSProperty('disabled', true)
    await screenshot(page, 'de-assistent-antwort-fokus')

    await page.reload()
    await expect(page.getByText('Eine Fotowand für das Fest')).toBeVisible()
    await expect(page.getByText('Rahmen bauen')).toBeVisible()
    await expect(projectField).toHaveJSProperty('value', id)

    // "Neu beginnen": both choices back on "Automatisch" (A-18).
    await page.getByRole('button', { name: 'Neu beginnen' }).click()
    await expect(projectField).toHaveJSProperty('value', '')
    await expect(projectField).toHaveJSProperty('disabled', false)
  })

  test('the saved draft of an idea is in the preview without asking Claude', async ({ page }) => {
    const name = `Apéro ${Date.now().toString(36)}`
    const { id, milestone } = project(name)

    artisan('tinker', `--execute=${[
      `$admin = App\\Models\\User::where("email", "admin@e2e.test")->first();`,
      `$draft = json_encode(["format" => "planer-v2", "excerpt" => true, "project" => (object) [], "milestones" => [["id" => "m-${milestone}", "title" => "Vorbereitung", "todos" => [["id" => "t-new-1", "title" => "Fotowand", "tasks" => [["id" => "k-new-1", "title" => "Stoff besorgen", "status" => "planned"]]]]]]]);`,
      `App\\Models\\Idea::factory()->create(["user_id" => $admin->id, "project_id" => ${id}, "title" => "Fotowand ${name}", "draft" => $draft]);`
    ].join(' ')}`)
    const ideaId = artisan('tinker', `--execute=echo App\\Models\\Idea::where("title", "Fotowand ${name}")->value("id");`).trim().split(/\s+/).at(-1)!

    await signIn(page)
    const claude = await fakeClaude(page, milestone)

    await page.goto(`/assistant?idea=${ideaId}`)
    await expect(page.getByText('Der gespeicherte Entwurf der Idee steht in der Vorschau.')).toBeVisible()
    await expect(page.getByText('Stoff besorgen')).toBeVisible()
    await expect(page.locator('[data-testid="assistant-project"]')).toHaveJSProperty('value', id)
    await expect(page.getByRole('button', { name: 'Jetzt eintragen' })).toBeEnabled()
    expect(claude.calls).toBe(0)
    await screenshot(page, 'de-assistent-idee-entwurf')
  })

  // Auftrag 129 C: a new label in an existing project shows in the preview and is created with "Jetzt eintragen".
  for (const language of ['de', 'en'] as const) {
    test(`new labels in an existing project: preview section and import (${language})`, async ({ browser }) => {
      test.setTimeout(180_000)
      // The sign-in helpers read German texts: sign in in German, then open the session in the language of the test.
      const signedIn = await browser.newContext({ locale: 'de-CH' })

      await signIn(await signedIn.newPage())

      const state = await signedIn.storageState()

      // The language cookie of the German session would win over the browser language.
      state.cookies = state.cookies.filter(cookie => cookie.name !== 'locale')

      await signedIn.close()

      const context = await browser.newContext({ locale: language === 'de' ? 'de-CH' : 'en-US', storageState: state })
      const page = await context.newPage()
      const stamp = Date.now().toString(36)
      const { id, milestone } = project(`Labels ${stamp}`)
      const key = `photo_${stamp}`
      const text = language === 'de' ? { send: 'Senden', now: 'Jetzt eintragen', heading: 'Neue Labels' } : { send: 'Send', now: 'Add now', heading: 'New labels' }

      try {
        await fakeClaude(page, milestone, null, { key, de: `Foto ${stamp}`, en: `Photo ${stamp}` })
        await page.goto(`/assistant?project=${id}`)
        await page.locator('wa-textarea textarea').fill(language === 'de' ? 'Fotowand mit Label' : 'Photo wall with a label')
        await page.getByRole('button', { name: text.send }).click()

        await expect(page.getByRole('heading', { name: text.heading })).toBeVisible()
        await expect(page.locator('.plan-labels', { hasText: key })).toContainText(`Foto ${stamp}`)
        await screenshot(page, `${language}-assistent-neue-labels`)

        await page.getByRole('button', { name: text.now }).click()
        await expect.poll(() => artisan('tinker', `--execute=echo App\\Models\\Label::where("project_id", ${id})->where("key", "${key}")->count();`).trim().split(/\s+/).at(-1)).toBe('1')
      } finally {
        await context.close()
      }
    })
  }

  test('narrow screen: the inputs stay compact', async ({ page }) => {
    await page.setViewportSize({ width: 390, height: 844 })
    const name = `Schmal ${Date.now().toString(36)}`
    const { id } = project(name)

    await signIn(page)
    await page.goto(`/assistant?project=${id}`)
    await expect(page.locator('[data-testid="assistant-project"]')).toHaveJSProperty('value', id)

    const input = await page.locator('.chat-input').boundingBox()

    expect(input!.height).toBeLessThan(844 / 2)
    await screenshot(page, 'de-assistent-schmal-390')
  })

  test('words of the preview and the voice hint (Auftrag 121 C): assignee with name, provider named before the first recording', async ({ page }) => {
    // Chromium has the recognition; the stub only makes sure it is there in headless runs.
    await page.addInitScript(() => {
      (window as unknown as Record<string, unknown>).webkitSpeechRecognition ??= class { start() {} stop() {} }
    })
    const { id, milestone } = project(`Worte ${Date.now().toString(36)}`)

    await signIn(page)
    await fakeClaude(page, milestone, 'admin@e2e.test')
    await page.goto(`/assistant?project=${id}`)

    await expect(page.locator('.chat-voice-hint')).toContainText('Google')
    await screenshot(page, 'de-assistent-sprachhinweis')

    await page.locator('wa-textarea textarea').fill('Eine Fotowand')
    await page.getByRole('button', { name: 'Senden' }).click()

    const task = page.locator('wa-tree-item', { hasText: 'Stoff besorgen' }).first()

    await expect(task).toBeVisible()
    await expect(task).not.toContainText('admin@e2e.test')
    await expect(task.locator('.user-line-name')).toBeVisible()
    await screenshot(page, 'de-assistent-zustaendige-name')
  })

  test('narrow screen: a reload before the first message keeps the project, the introduction gives way', async ({ page }) => {
    await page.setViewportSize({ width: 390, height: 844 })
    const { id } = project(`Reload ${Date.now().toString(36)}`)

    await signIn(page)
    await page.goto(`/assistant?project=${id}`)
    await expect(page.locator('[data-testid="assistant-project"]')).toHaveJSProperty('value', id)
    await page.reload()
    await expect(page.locator('[data-testid="assistant-project"]')).toHaveJSProperty('value', id)
    await expect(page.locator('.empty-state-description')).toBeHidden()
    await expect(page.getByRole('button', { name: 'Senden' })).toBeInViewport()
    await screenshot(page, 'de-assistent-schmal-390-leer')
  })
})
