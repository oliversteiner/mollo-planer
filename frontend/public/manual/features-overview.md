# Features at a glance

- Right: –
- Tools: –
- Pages of the app: –

This task is done by people in the app. The steps are in the help of the app (Help).

## Purpose

This page lists what the planner can do today, by area, and what is planned. Each area has its own chapter or will get one; this page is the map. Status: 23 December 2026.

### Accounts and security

- **Sign in:** with email and password or with a passkey. You stay signed in as long as you use the app (chapter «Sign in and stay signed in»).
- **Registration:** with email confirmation. An admin approves or declines new accounts. You can also invite people by email.
- **Second factor for everyone:** an authenticator app with recovery codes, or passkeys. Until it is set up, the app asks for it first.
- **Password reset** and a password policy.
- **Sensitive actions** ask for your password in the same dialog.
- **Profile:** name, email, password, avatar, notification settings, personal access tokens and Claude access.
- **User administration:** create, edit and delete people, approve or decline accounts, reset the second factor.
- **Sign in with the planner** in other apps (OAuth with OpenID Connect), with client administration for admins.

### Rights and roles

- **Roles and functions:** a matrix of rights, standard roles, duplicating, resetting, a default role for new people.
- **Project roles and members:** each project has its own members and roles.
- **Visibility:** you only see what you may see. Rights are checked on the server, never only in the interface.
- **Rights overview** under System.

### Projects and plan

- **Projects:** create, edit, archive, delete, manage members; a repository field with a GitHub link for commits.
- **Milestones** with version, release, due date and price; ordered by version.
- **ToDos and tasks** with status (idea, planned, open, in progress, review, done), user story, due date and assignee. The status of ToDos and milestones follows from their tasks.
- **Several commits per task** (chapter «Create and edit a task»).
- **Kanban board, My tasks and Dashboard** as ways in.
- **Timeline** and **statistics** for each project.
- **Comments** on tasks, with formatted text, and **emails** when you are assigned a task or someone comments.
- **Labels** for kind, phase and status, each with an English key that you can set. The assistant may propose new labels.
- **Trash:** restore or delete for good.
- **Project templates:** from a file or from an existing project.

### Assistant and ideas

- **Ideas:** collect proposals, adopt or discard them. Each project can hold background text and files for the assistant (its context).
- **Assistant:** chat by typing or speaking, with a preview of the plan before anything changes.

### Plan as a file and tools

- **Plan file** in the format `planer-v2` (JSON or Markdown): export, import with a dry run, and a revision that protects against overwriting newer changes.
- **Command line** `mollo-planer`: validate, convert, pull, push and sync a plan with a file in your repository. A GitHub Action template and a webhook per project are part of it.

### Agents and MCP

- **Agent accounts** with their own role and rights; they can be switched on and off.
- **Agent tokens:** create and revoke them, and decide which projects an agent may use.
- **Agent templates:** persona, start prompt, model and tool; built-in and your own, plus rules shared by all agents. The app prepares the start configuration for an agent.
- **MCP server** with tools for plans, tasks, comments, ideas and finding items by reference, with a guide under `/mcp/` and `llms.txt`. The tools read in small steps, so an agent spends few tokens (chapter «Change tasks over MCP»).
- **Usage log** of the MCP calls, without their content.
- **Command line** `mollo-planer agent`: set up and start an agent with your tool.
- **Manual for agents** next to the help in the app.

### Documents

- **Documents per project** in Markdown, with kinds, an owner, readable or private, and sharing with single people.
- **Version history** with comparison, a dialog for conflicts and restoring older versions.
- **PDF export** with letterhead, and handing a document over to another person.

### Billing

- **Customers** with a structured address for the Swiss QR bill.
- **Prices per milestone,** an overview of what is billable and a price switch per project.
- **Invoices:** draft, issue, mark as paid, cancel; number format and Swiss QR bill as PDF.
- **Sender, letterhead** and a sample invoice.

### Help and usability

- **Command palette** (⌘K) for pages, projects and actions.
- **Find by reference:** enter `k-12`, `t-3` or `m-5` in the command palette (also `p-` projects, `i-` ideas, `d-` documents) and jump there; in a project, `M13` finds the milestone with that number. Tasks, ToDos and milestones show their reference, and the assistant understands references in your message.
- **Zen view:** a calm view without side areas, in three levels.
- **Light and dark** appearance, **German and English.**
- **Editor** for formatted text, an icon picker, local drafts, a warning about unsaved changes and voice input.
- **Help in the app** with a chapter for each function, example prompts you can copy.

### Operation

- **Version and build** shown in the app and in the status.
- **System pages:** status, version, rights and a read-only view of the database (needs its own right).
- **Deploy scripts** and backup and restore of database and files.
- **Queue by cron** for hosts without a permanent worker.

## Good to know

- **Planned** means: decided or proposed, not built yet. There are no dates and no promises. The list changes; whoever delivers a function moves it up to the areas above.
- Some functions need a right. If you do not see a page or a button described here, ask an admin.

### Planned

- **Full-text search** in the command palette, on a search page, in comments and documents, and through MCP. (planned)
- **Help:** a «?» on every page and a search in the manual. (planned)
- **Activity log:** who changed what and when, filtered by person or agent, with an overview of what agents did. (planned)
- **Deactivate and reactivate people** instead of deleting them. (planned)
- **Archive ideas** and follow what became of them. (planned)
- **Fixed scope and containers** for milestones, and **themes** across milestones and ToDos. (planned)
- **Personal project folders** in the sidebar. (planned)
- **Attachments on tasks** (files, images, PDF) and MCP tools for documents and attachments. (planned)
- **Task dependencies and blockers,** and **acceptance criteria** with proof when a task is done, readable through MCP. (planned)
- **Kanban for large projects.** (planned)
- **Push notifications** in the browser and a badge on the app icon; a hint when a new version is available. (planned)
- **Webhooks** on events such as status changes, comments and assignments. (planned)
- **MCP:** fixed error codes with a hint whether to retry, safe repeating of create calls, a schema version in `whoami`. (planned)
- **Device access** for native apps: list devices, revoke them, sign out everywhere after a password change. (planned)
- **Copy button** for the 2FA key. (planned)
- **Install without a shell:** a release package and setup in the browser. (under consideration)
- **Calendar view** for due dates, read only. (under consideration)

## Example prompts

- Explain what the planner can do today and what is only planned, using the chapter «Features at a glance».
- Which functions of the planner can an agent use through MCP, and which only people in the app?
