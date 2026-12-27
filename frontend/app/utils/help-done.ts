/** Tells the help that an action is done (hilfe.md §2). Call it after the answer of the server, with the id of `data-help`. */
export function helpDone(id: string): void {
  window.dispatchEvent(new CustomEvent('help:done', { detail: { id } }))
}
