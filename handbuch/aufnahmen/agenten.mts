import { artisan } from '../../frontend/e2e/support/helpers'
import { relabel } from '../../frontend/e2e-manual/recording'
import type { Recording } from '../../frontend/e2e-manual/recording'

/**
 * Pictures of «Agent einsetzen»: the tab with the templates, the dialog «Agent anlegen» from a template (filled, not
 * sent), the tab with the steps for the computer. The names and the address of the throwaway installation are replaced
 * by neutral ones before the picture (relabel).
 */
const PROJECT = { de: 'Website-Relaunch', en: 'Website relaunch' }

/** The address of the planer in the commands: a neutral one instead of localhost. */
async function neutralAddress(page: Parameters<typeof relabel>[0]): Promise<void> {
  const origin = await page.evaluate(() => location.origin)
  await relabel(page, { [origin]: 'https://planer.example.com' })
}

const recording: Recording = {
  chapter: 'agenten',
  shots: [
    {
      name: 'vorlagen',
      take: async (page) => {
        await page.goto('/admin/agents?tab=templates')
        await page.locator('.template-card').first().waitFor()

        return page.locator('wa-tab-panel[name="templates"]')
      },
    },
    {
      name: 'dialog',
      take: async (page, { t, lang }) => {
        // A taller window, so the dialog is not scrolled halfway.
        await page.setViewportSize({ width: 1280, height: 1300 })
        await page.goto('/admin/agents?tab=templates')
        await page.locator('.template-card', { has: page.locator('.template-name', { hasText: /^\s*Coder\s*$/ }) }).locator('.template-use').click()
        const dialog = page.locator(`wa-dialog[label="${t('agents.new.title')}"]`)
        await dialog.locator('wa-input input').first().fill('Kim')
        await dialog.locator('wa-checkbox').first().click()
        await relabel(page, { 'E2E Dokumente': PROJECT[lang] })

        return dialog.locator('[part~="dialog"]').first()
      },
    },
    {
      name: 'einsetzen',
      take: async (page) => {
        // Steps 3 and 4 need an active agent: one from the template «Coder» in the throwaway database.
        artisan('tinker', '--execute=App\\Models\\User::where("name", "Kim")->where("is_agent", true)->exists() || App\\Models\\User::factory()->agent()->create(["name" => "Kim"]);')
        await page.setViewportSize({ width: 1280, height: 2200 })
        await page.goto('/admin/agents?tab=launch')
        const panel = page.locator('wa-tab-panel[name="launch"]')
        await panel.getByText('mollo-planer agent setup').waitFor()
        await neutralAddress(page)
        // The identifier of the factory agent (a random name) as a neutral one.
        const setup = (await panel.getByText('mollo-planer agent setup').first().textContent()) ?? ''
        const slug = setup.trim().split(/\s+/).pop() ?? ''

        if (slug && slug !== 'setup') {
          await relabel(page, { [slug]: 'kim' })
        }

        return panel
      },
    },
  ],
}

export default recording
