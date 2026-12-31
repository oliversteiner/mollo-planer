import type { HelpFunction } from '~/help/functions'

/**
 * Tells the help that an action is done (hilfe.md §2), with the id of `data-help`. For actions that end with the answer of
 * a mutation, HELP_MUTATIONS in help/functions.ts does it; call this where there is no such mutation, never in the handler of
 * the button before the result is known.
 */
export function helpDone(id: HelpFunction): void {
  window.dispatchEvent(new CustomEvent('help:done', { detail: { id } }))
}
