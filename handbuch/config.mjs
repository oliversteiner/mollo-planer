// What the manual of this app is made of (Auftrag 157): the build (frontend/scripts/manual/) knows no area, no page and
// no right by itself. Another app has its own file like this one. All paths start at the root of the repository.

export default {
  /** Areas of the manual, in the order of the overview (next-work/54-handbuch-konzept.md, «Kapitel»); their names are help.areas.<area> in the language files. The appendix comes last by itself. */
  areas: ['first-steps', 'projects', 'plan', 'kanban', 'my-tasks', 'comments', 'documents', 'ideas', 'assistant', 'templates', 'trash', 'statistics', 'calm', 'planer-file', 'agents', 'admin'],

  /** Head of the output for agents. */
  texts: {
    en: { title: 'Mollo Planer manual for agents', intro: 'What each function does, its limits, the tools of the MCP server and prompts to hand it over. Without the steps for people (those are in the help of the app).' },
    de: { title: 'Mollo Planer: Handbuch für Agenten', intro: 'Was jede Funktion bringt, ihre Grenzen, die Werkzeuge des MCP-Servers und Prompts, um sie zu übergeben. Ohne die Schritte für Menschen (die stehen in der Hilfe der App).' }
  },

  /** Where the manual must be complete: what the code has, each needs a chapter or a line in ohne-kapitel.txt. */
  inventory: {
    /** Folders with pages; the route of a page is its path in there. */
    pages: ['frontend/app/pages'],
    /** Enums with the rights: those of the base and those of the app. */
    rights: ['backend/app/Core/Rights/CoreRight.php', 'backend/app/Enums/Right.php'],
    /** Folders with entries of the command palette: every file that calls useCommands(…), and those named here (end of the path). */
    commands: { folders: ['frontend/app', 'frontend/layers'], files: ['utils/commands.ts', 'CommandPalette.vue'] },
    /** Lists of the tools of the MCP server (each kept by a backend test). */
    tools: ['backend/tests/Fixtures/mcp-tools-list.json']
  }
}
