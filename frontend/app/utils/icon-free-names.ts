/**
 * Font Awesome Free does not have every icon the app names (the code keeps the names of Duotone Light). With Free the
 * libraries ask for the icon on the right instead; with Pro this list is not used (utils/wa-icons.ts).
 *
 * The keys are the names of `allowedPro.icons` in scripts/check-no-new-pro.mjs plus h1 and h4, which the editor builds from
 * the level. tests/unit/icon-free-names.test.ts checks that every icon named in the code exists in Free or is listed here,
 * and that every icon on the right exists.
 */
export const freeIconNames: Readonly<Record<string, string>> = {
  // Rows and columns of a table: before and after the cursor.
  'arrow-up-to-line': 'arrow-up',
  'arrow-down-to-line': 'arrow-down',
  'arrow-left-to-line': 'arrow-left',
  'arrow-right-to-line': 'arrow-right',
  // Toolbar of the editor. Free has one icon "heading" for all levels, which would make the buttons look the same.
  'h1': '1',
  'h2': '2',
  'h3': '3',
  'h4': '4',
  'block-quote': 'quote-left',
  'square-code': 'file-code',
  'horizontal-rule': 'minus',
  // Overdue.
  'calendar-exclamation': 'calendar-xmark',
  // Collapse and expand all milestones.
  'chevrons-down': 'angles-down',
  'chevrons-up': 'angles-up',
  // Assistant: keep the plan as an idea, the chat, send.
  'floppy-disk-circle-arrow-right': 'floppy-disk',
  'message-bot': 'robot',
  'paper-plane-top': 'paper-plane',
  // Remove the picture of a person.
  'image-slash': 'image',
  'sun-bright': 'sun',
  // Empty the trash.
  'trash-can-xmark': 'trash-can'
}
