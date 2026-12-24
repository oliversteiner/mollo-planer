import { artisan } from '../../frontend/e2e/support/helpers'
import type { Recording } from '../../frontend/e2e-manual/recording'

/**
 * Pictures of «Vorschläge von Agenten annehmen»: a proposal card under «Für mich», the dialog to adopt it (not sent).
 * The proposal comes from tinker in the throwaway database, in the language of the picture, from an agent «Kim».
 */
const TITLE = { de: 'Kundenportal', en: 'Customer portal' }
const DESCRIPTION = {
  de: 'Ein Portal, in dem Kundinnen und Kunden ihre Aufträge und Rechnungen sehen. Der Entwurf beginnt mit der Anmeldung und der Übersicht.',
  en: 'A portal where customers see their orders and invoices. The draft starts with signing in and the overview.',
}
const PLAN = {
  de: { milestone: '1.0 · Erste Version', todos: [['Anmeldung', ['Konten anlegen', 'Passwort zurücksetzen']], ['Übersicht', ['Aufträge anzeigen', 'Rechnungen anzeigen']]] },
  en: { milestone: '1.0 · First version', todos: [['Sign-in', ['Create accounts', 'Reset password']], ['Overview', ['Show orders', 'Show invoices']]] },
} as const

function propose(lang: 'de' | 'en'): string {
  const title = `${TITLE[lang]} ${Date.now().toString(36)}`
  const plan = PLAN[lang]
  const todos = plan.todos.map(([todo, tasks], i) => ({
    id: `t-new-${i + 1}`,
    title: todo,
    tasks: tasks.map((task, j) => ({ id: `k-new-${i * 2 + j + 1}`, title: task, status: 'open' })),
  }))
  const draft = JSON.stringify({ format: 'planer-v2', revision: 0, project: { name: TITLE[lang], locale: lang, members: [] }, milestones: [{ id: 'm-new-1', title: plan.milestone, todos }] })
  const description = JSON.stringify({ type: 'doc', content: [{ type: 'paragraph', content: [{ type: 'text', text: DESCRIPTION[lang] }] }] })

  artisan('tinker', `--execute=${[
    '$agent = App\\Models\\User::where("name", "Kim")->where("is_agent", true)->first() ?? App\\Models\\User::factory()->agent()->create(["name" => "Kim"]);',
    '$admin = App\\Models\\User::where("email", "admin@e2e.test")->first();',
    `App\\Models\\Idea::factory()->create(["user_id" => $agent->id, "addressed_to_user_id" => $admin->id, "kind" => App\\Enums\\IdeaKind::PROJECT, "title" => base64_decode("${Buffer.from(title).toString('base64')}"), "description" => json_decode(base64_decode("${Buffer.from(description).toString('base64')}"), true), "draft" => base64_decode("${Buffer.from(draft).toString('base64')}")]);`,
  ].join(' ')}`)

  return title
}

const recording: Recording = {
  chapter: 'vorschlaege-annehmen',
  shots: [
    {
      name: 'karte',
      take: async (page, { lang }) => {
        const title = propose(lang)
        await page.goto('/ideas?filter=for-me')
        const card = page.locator('wa-card', { hasText: title })
        await card.waitFor()
        await page.evaluate(value => sessionStorage.setItem('manual-proposal', value), title)
        // The title without the suffix that keeps it unique in the shared database.
        await card.evaluate((element, [from, to]) => {
          element.setAttribute('data-manual-shot', '')
          for (const node of element.querySelectorAll('h2, h3')) {
            if (node.textContent?.includes(from)) node.textContent = to
          }
        }, [title, TITLE[lang]])

        // Found by the mark: the title no longer carries the suffix.
        return page.locator('wa-card[data-manual-shot]')
      },
    },
    {
      name: 'annehmen',
      take: async (page, { t }) => {
        await page.setViewportSize({ width: 1280, height: 1300 })
        const title = await page.evaluate(() => sessionStorage.getItem('manual-proposal') ?? '')
        await page.goto('/ideas?filter=for-me')
        const card = page.locator('wa-card', { hasText: title })
        await card.getByRole('button', { name: t('ideas.adoptProject') }).click()
        const dialog = page.locator('wa-dialog[open]')
        await dialog.getByRole('button', { name: t('ideas.adopt.confirmProject') }).waitFor()

        return dialog.locator('[part~="dialog"]').first()
      },
    },
  ],
}

export default recording
