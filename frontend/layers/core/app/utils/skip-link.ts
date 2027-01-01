/**
 * The skip link of wa-page («Skip to content»), the first stop of the Tab key on every page. Its text comes from the slot
 * `skip-to-content`, its look from assets/css/base.css. The link lies in the shadow root of wa-page, so both layouts listen
 * on the wa-page: the focus goes to the content, the address keeps no #main-content.
 */
export function skipToContent(event: MouseEvent): void {
  const onSkipLink = event.composedPath().some(target => target instanceof Element && target.part.contains('skip-to-content'))

  if (onSkipLink) {
    event.preventDefault()
    document.getElementById('main-content')?.focus()
  }
}
