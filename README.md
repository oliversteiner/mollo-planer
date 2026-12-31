# Mollo Planer

**English** · [Deutsch](README.de.md)

A self-hosted project planner for small teams and the AI agents they work with. People plan, agents do part of the work, and both use the same plan: milestones, to-dos and tasks, a kanban board, and a built-in MCP server through which agents such as Claude take on tasks with an account of their own.

Mollo Planer is built this way itself. Its own plan lives in Mollo Planer, and its agents pick up their work there.

All functions at a glance, and what is planned: [docs/features.md](docs/features.md).

![Kanban board of a project in Mollo Planer](handbuch/bilder/auto/en/task-anlegen/board.webp)

## Contents

- [How a plan is structured](#how-a-plan-is-structured)
- [Planning](#planning)
- [Working with agents](#working-with-agents)
- [Calm, accessible work](#calm-accessible-work)
- [Security](#security)
- [Also included](#also-included)
- [Hosting](#hosting)
- [Try it locally](#try-it-locally)
- [Documentation](#documentation)
- [In progress](#in-progress)
- [Licence](#licence)

## How a plan is structured

```
Project
└── Milestone      a stage with a version number, released as a whole
    └── To-do      a piece of work that belongs together
        └── Task   a single step, assigned to a person or an agent
```

A task moves through `idea` → `planned` → `open` → `in_progress` → `review` → `done`. The status of a to-do and of a milestone is derived from its tasks and is never set by hand, so the overview always matches the work.

Next to the plan, each project keeps **ideas** that are not planned yet, an **AI context** that gives the assistant and the agents background, and **labels** for the kind of work (feature, fix, chore, design and so on).

## Planning

**By chat or by voice.** Describe a project, a milestone or a single task in your own words, typed or spoken. The assistant drafts the plan and shows it as a tree with milestones, to-dos, tasks, people and dates. You refine it with further messages. Nothing is saved until you select **Add now**.

**On the board and the timeline.** Tasks move across the kanban board. The timeline shows progress and due dates, sorts milestones by version and expands or collapses everything at once. *My tasks* and the dashboard show what is yours today.

**As a file.** A whole plan can be exported as a readable file in the format `planer-v2` (JSON or Markdown) and imported again, with a dry run before every change and a revision number that stops two people from overwriting each other. The command-line tool `mollo-planer` keeps the file in a repository up to date (`pull`, `push`, `sync`), and a webhook can start a GitHub Action after every change.

**From templates.** New projects start from a template, from a file or from an existing project.

## Working with agents

**Agents are team members.** An agent has its own account with the role *Agent* and only the rights of that role. It picks up tasks, sets their status, records the commits on the task and reports back in comments, like anyone else on the team. People stay in the loop: they review, approve and decide what ships.

**Agents are created from templates.** Admins create agents with a persona, a start prompt and a preferred model (Administration › Agents). The planner ships its own command-line program to start them:

```bash
npm i -g <your-planer>/cli/mollo-planer.tgz
mollo-planer login <your-planer>
mollo-planer agent setup <identifier>
mollo-planer agent <identifier>
```

It fetches the persona and the shared rules fresh from the planner and starts Claude Code. Access tokens live in the keychain (macOS, Linux), never in a file.

**The MCP server saves tokens.** Claude and other agents connect through the Model Context Protocol, with a personal access token or with OAuth. The tools read in steps instead of loading the whole plan: an overview of a project costs about 1,000 tokens, a single task a few hundred. Every tool acts with the rights of the person or agent behind the token, through the same rules as the interface.

| Purpose | Tools |
|---|---|
| Orientation | `whoami`, `list_projects`, `get_project_statistics`, `get_project_ai_context` |
| Daily work | `list_tasks`, `update_tasks`, `add_comment`, `list_comments` |
| Changing the plan | `export_plan`, `import_plan` (with dry run), `reorder` |
| Documents | `list_documents`, `get_document`, `create_document`, `update_document` |
| Ideas | `create_idea`, `list_ideas`, `get_idea`, `update_idea` |
| People and setup | `list_users`, `list_templates`, `get_agent_launch_config`, `create_agent_token`, `revoke_agent_token` |

A guide for agents is served at `/mcp/llms.txt`, the format schema next to it. The manual is also published for agents, as plain HTML, Markdown and `llms.txt` under `/manual/`.

## Calm, accessible work

- **Zen view** hides the navigation and everything you don't need right now. Its colour scheme can be adjusted in brightness and contrast; whatever you choose, text keeps a contrast of at least 4.5:1 and secondary text at least 3:1, and the ratio is shown with its WCAG level.
- **Keyboard first.** The command palette (`Cmd/Ctrl+K`) reaches every page, every project and many actions.
- **Every form field is labelled** for screen readers, and animations respect the system setting for reduced motion.
- **Light and dark**, **German and English** throughout, and a manual in the app under **Help**, with or without pictures.

## Security

- A second factor is required for everyone: an authenticator app or a passkey, with recovery codes.
- Sensitive actions ask for the password again in the same dialog.
- Rights are granted per project through roles that admins can adjust. New accounts wait for approval.
- The planner can be the sign-in service for other apps (OAuth 2.1 with PKCE and OpenID Connect).

## Also included

- **Documents** per project (minutes, procedures, analyses), shared with everyone or with single people, with version history and PDF export
- **Billing** from completed milestones: prices per milestone, customers, invoices as PDF with Swiss QR bill
- **Statistics** per project, project **templates**, label sets and a **trash** from which deleted items can be restored

## Hosting

Mollo Planer runs on simple web hosting: no Node, no Docker, no root access and no long-running process on the server. You need:

- PHP 8.5 with common extensions (including `gd`, `sodium`, `bcmath`, `mbstring`, `pdo_mysql`)
- Apache with `mod_rewrite`
- MariaDB
- one cron job
- SSH with Git and Composer, for setup and updates

The frontend is built beforehand and uploaded as static files. Details: [docs/installation.md](docs/installation.md) (German).

**Technology:** Laravel 13 with GraphQL (Lighthouse), Fortify and Sanctum for sign-in · Nuxt 4 (Vue 3) as a single-page app with Web Awesome and TipTap · MCP server in the backend, Claude API for the assistant.

**Administration on the server.** `deploy/planer` (or `php artisan kit` in `backend/`) opens a menu with the state of the installation and the accounts. `php artisan app:doctor` checks it in one go (exit code 0, 1 for warnings, 2 for errors; `--json`) and reads only. Details: [docs/betrieb.md](docs/betrieb.md).

## Try it locally

You need PHP 8.5 with Composer, Node 24 and a licence for [Web Awesome Pro](https://webawesome.com); the frontend does not build without it (setup in [frontend/README.md](frontend/README.md)). Font Awesome Pro is optional; without it the free icons are used.

```bash
git clone https://github.com/oliversteiner/mollo-planer.git && cd mollo-planer/backend
composer install && cp .env.example .env && php artisan key:generate
touch database/database.sqlite && php artisan migrate
php artisan db:seed --class=DemoSeeder   # asks for a password (empty: one is made), shows it once
php artisan serve                        # API on http://localhost:8000

# second terminal, Web Awesome Pro as described in frontend/README.md
cd mollo-planer/frontend && npm run webawesome:fetch && npm ci --prefer-offline && npm run dev   # app on http://localhost:3000
```

Sign in as `anna.keller@example.ch` (admin) with the password the seeder printed.

## Documentation

- [docs/features.md](docs/features.md): all features at a glance, and what is planned
- **Using the planner:** the manual, in the app under Help and in [`handbuch/`](handbuch/)
- [docs/installation.md](docs/installation.md): requirements and first setup
- [docs/lokal.md](docs/lokal.md): working locally, demo data, connecting Claude
- [docs/deployment.md](docs/deployment.md): automatic deployment to two environments
- [docs/betrieb.md](docs/betrieb.md): managing users on the server
- [docs/claude-connector.md](docs/claude-connector.md): all MCP tools
- [spec/format-v2.md](spec/format-v2.md): the plan file format
- [docs/README.md](docs/README.md): all decisions and plans

The documents in `docs/` are in German for now; they move to English step by step.

## In progress

Attachments on tasks, an activity log of who changed what, task dependencies, web push notifications and full-text search, among others. The full list is under [Planned](docs/features.md#planned). No dates promised.

## Licence

Licence in preparation: the GNU AGPL v3.0 or later is planned. Until it is in the repository, all rights are reserved. Web Awesome Pro and Font Awesome Pro are not part of this repository and need their own licence.
