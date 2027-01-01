# Kit map: core, identity and app

Status: 2026-12-17, Auftrag 123 (K1, replaces step R1 of Auftrag 44). Concept: `docs/starter-kit.md`. Nothing has been moved; this page only rates what exists.

K2a (Auftrag 125, 2026-12-26): areas have a contract (`Core\Rights\RightsScope`), the rows and numbers it touches are updated; units added since 2026-12-17 by other work are not counted yet.

K2b (Auftrag 125, 2026-12-26): the rights are split. The base has its own (`Core\Rights\CoreRight`), the planner registers its rights (`Enums\Right`) in `Core\Rights\RightsCatalog` through `Support\PlannerRights`. The GraphQL enum `Right` is unchanged; splitting the schema is K5.

K2c (Auftrag 125, 2026-12-26): agents know their areas only through `Core\Agents\AgentAreas` (in the planner: `Services\ProjectAgentAreas`). Nothing is left for K2; what needs the user split (member search) is K3, the schema types K5, the two agent components K6.

K3a (Auftrag 126, 2026-12-27): `Models\User` holds only the account; what the planner adds is in the trait `Models\Concerns\HasPlannerRelations`. `GraphQL\Queries\MemberCandidates` is core: it knows the area only through `Core\Rights\AreaDirectory` (in the planner: `Services\ProjectAreaDirectory`) and the right to create one only through `RightsCatalog::$createArea`. The cut through `type User` is written down under K5.

K3b (Auftrag 126, 2026-12-27): deleting an account is core (`Services\UserDeletion`, `Observers\UserObserver`, moved with K6). What the app holds for an account, and why it keeps one, it registers through `Core\Accounts\AccountHoldings` (in the planner: `Services\PlannerAccountHoldings`). The app's data still follows the account through its foreign keys, so there is nothing to clean up in code and no event of its own.

The map rates every unit of the planner as one of four kinds, so the later steps K2 to K6 (and H1, H2) know what to move, what to split and what stays:

* **core**: belongs in the base package of the kit (`core` package, Nuxt layer `layers/core`): shell, accounts, rights and roles, agents and tokens, MCP framework, settings, mails, languages, PDF frame.
* **identity**: belongs in the identity module (`identity`, `layers/identity`): registration, sign-in, password, 2FA, passkeys, approval, the OAuth/OIDC sign-in service.
* **app**: stays in the planner: projects, milestones, todos, tasks, documents, ideas, templates, labels, the planner format, the assistant, statistics. Billing is app for now and may become an optional module later.
* **mixed**: is both; the reason says how to split it. The list of mixed units below is the work list for K2 to K6.

Columns: **Unit** · **Kind** · **Reason** · **Target in the kit** · **Coupling**: for core, identity and mixed units the app or mixed classes (backend) or files (frontend) it uses; app units may use anything and show «–» · **Step**: the step that moves or splits it (K2 rights through a contract, K3 separate the user, K4 menu as data and registrations, K5 split the schema, K6 move into `App\Core` / `layers/core`, H1/H2 manual and help anchors); «–» when nothing is left to do.

## Numbers

Units per kind. To measure progress, count again after each step: core and identity grow inside `App\Core`, mixed shrinks.

| Part | core | identity | app | mixed | all |
|---|---|---|---|---|---|
| Backend: classes | 146 | 65 | 233 | 11 | 455 |
| Backend: config | 16 | 2 | 1 | 2 | 21 |
| Backend: language files | 6 | 4 | 12 | 4 | 26 |
| GraphQL: types | 36 | 3 | 110 | 11 | 160 |
| GraphQL: Query and Mutation | 44 | 6 | 109 | 8 | 167 |
| Frontend: pages | 13 | 11 | 26 | 3 | 53 |
| Frontend: components | 52 | 9 | 55 | 8 | 124 |
| Frontend: composables | 21 | 3 | 10 | 5 | 39 |
| Frontend: utils | 22 | 1 | 14 | 3 | 40 |
| Frontend: queries (graphql/*.ts) | 8 | 0 | 14 | 0 | 22 |
| Frontend: layouts, plugins, middleware, CSS | 10 | 1 | 1 | 4 | 16 |
| Frontend: language keys (de.json, en.json) | 23 | 3 | 22 | 4 | 52 |
| Manual: couplings | 0 | 0 | 0 | 4 | 4 |
| Zen and command palette | 0 | 0 | 0 | 2 | 2 |
| **All** | **397** | **108** | **607** | **69** | **1181** |

`App\Core` today: 79 classes (Accounts 14, Agents 19, Identity 23, Pdf 8, Rights 8, Search 7). 22 of them import something outside `App\Core`; 17 of those import something the test counts as the planner (21 imports, all listed in `backend/tests/Architecture/core-exceptions.php`).

## The rule and the test

**Code under `App\Core` uses only `App\Core` and the classes this map rates core or identity.** Everything else is the planner (app or mixed) and may be used from `App\Core` only while it is listed as a known exception.

* Test: `backend/tests/Architecture/CoreBoundaryTest.php` (PHPUnit, suite `Architecture`, runs with `composer test` and `composer test:mariadb`; reads the files with the PHP tokenizer and takes well under a second).
* Allowed outside `App\Core`: `backend/tests/Architecture/core-basis.php`, the classes rated core or identity here that K6 has not moved yet. The test checks that each still exists outside `App\Core` and is rated core or identity on this page.
* Known exceptions: `backend/tests/Architecture/core-exceptions.php`, one entry per class and imported class, with the step that removes it. The test fails on every new import of the planner and on every entry that is no longer needed: the list can only shrink.
* `App\Core\Search`, `App\Core\Push`, `App\Core\Activity` and `App\Core\Admin` start clean: no exceptions there. The test skips a namespace that does not exist yet.
* The classes `App\Core` must not use are, in short: `App\Models\User` (until K6: it holds only the account since K3a, but its imports count as core only when the class is in `App\Core`), `App\Enums\Right` (the rights of the planner; the base has `App\Core\Rights\CoreRight`), `App\Models\Project` and the project membership (agents: through `Core\Agents\AgentAreas`; finding an area and its members: through `Core\Rights\AreaDirectory`), all of `App\Planer`, `App\Assistant`, `App\Observers`, `App\Webhooks`, the domain models (`Milestone`, `Todo`, `Task`, `Idea`, `Document`, `Label`, `Comment`, `Template`, …), the domain services, policies, rules and resolvers. The exact list is every unit rated app or mixed below.
* Frontend: `frontend/tests/unit/kit-boundary.test.ts` checks that files under `frontend/layers/core` import nothing of the app (`~/…`, `@/…`, or a relative path out of the layer). The layer does not exist yet; the test is skipped until K4 creates it.

## Work list: mixed units by step

#### H1 · Detach the manual from the planner (9)

* `components/help/ChapterNav.vue` (Frontend: components): navigation in the kit, chapters from the app
* `components/help/Toc.vue` (Frontend: components): navigation in the kit, chapters from the app
* `pages/help/[id].vue` (Frontend: pages): help pages in the kit, chapters from the app
* `pages/help/index.vue` (Frontend: pages): help pages in the kit, chapters from the app
* `utils/manual.ts` (Frontend: utils): loader in the kit, data from the app
* `help.*` (40) (Frontend: language keys (de.json, en.json)): flow in the kit, chapter texts of the app
* H-1 · One source for all chapters: `handbuch/de`, `handbuch/en` (header `scope: core` or `app`), built by `frontend/scripts/manual.mjs` into `app/data/manual/*.json` and `public/manual/` (Manual: couplings): build script and core chapters in the kit (neutral with `{{app:name}}`, H4), app chapters in its repo; the script reads both sources
* H-2 · `manual.mjs` reads the labels from `frontend/i18n/locales/<lang>.json` (Manual: couplings): kit chapters only with keys of `layers/core`; after the language files are split (K6)
* H-3 · Chapters name pages, rights (`Right`), MCP tools and commands; `pages/help/[id].vue` resolves them with `rightEnum` and shows the text with `RichTextView` (Manual: couplings): rights through the registration (K2), the text view as a kit building block

#### H2 · Help anchors into the kit part (1)

* H-4 · Help anchors `data-help` and the event `help:done` in app components (BillingCard, Idea List, CommitList, Kanban) and in core (Version); `agent/LaunchSteps.vue` reads chapters directly (Manual: couplings): mechanism (anchor, event, tips) in the kit, ids and tips per part

#### K4 · Menu as data (shell, palette, zen, registrations) (22)

* `Mcp\ServerInstructions` (Backend: classes): server in the kit, the app registers name, instructions and tools
* `Mcp\Servers\MolloPlanerServer` (Backend: classes): server in the kit, the app registers name, instructions and tools
* `Tools\ToolRegistry` (Backend: classes): registration in the kit, the app registers its tools
* `config/mcp.php` (Backend: config): defaults in the kit, tool list of the app
* `assets/css/zen.css` (Frontend: layouts, plugins, middleware, CSS): with zen
* `components/command/CommandPalette.vue` (Frontend: components): palette in the kit, the app registers its commands
* `components/zen/MoodDrawer.vue` (Frontend: components): zen frame into the kit part (after K4)
* `components/zen/ZenShell.vue` (Frontend: components): zen frame into the kit part (after K4)
* `composables/useCommands.ts` (Frontend: composables): flow in the kit, the app registers its entries
* `composables/useViewMode.ts` (Frontend: composables): flow in the kit, the app registers its entries
* `composables/useViewShortcuts.ts` (Frontend: composables): flow in the kit, the app registers its entries
* `composables/useZen.ts` (Frontend: composables): flow in the kit, the app registers its entries
* `composables/useZenMood.ts` (Frontend: composables): flow in the kit, the app registers its entries
* `layouts/default.vue` (Frontend: layouts, plugins, middleware, CSS): shell in the kit renders menu data, the app registers entries and the project list
* `plugins/view-mode.ts` (Frontend: layouts, plugins, middleware, CSS): split with zen and view mode
* `plugins/zen-colors.ts` (Frontend: layouts, plugins, middleware, CSS): split with zen and view mode
* `utils/commands.ts` (Frontend: utils): registration in the kit, entries from the app
* `utils/zen-area.ts` (Frontend: utils): registration in the kit, entries from the app
* `zen.*` (27) (Frontend: language keys (de.json, en.json)): frame in the kit, contents of the app
* `command.*` (8) (Frontend: language keys (de.json, en.json)): palette in the kit, commands of the app
* Zen view: `components/zen/ZenShell.vue`, `MoodDrawer.vue`, `composables/useZen.ts`, `useZenMood.ts`, `utils/zen-area.ts`, `plugins/zen-colors.ts`, `assets/css/zen.css`, keys `zen.*` (Zen and command palette): zen frame into the kit part after K4, the app registers its areas
* Command palette: `components/command/CommandPalette.vue`, `composables/useCommands.ts`, `useViewShortcuts.ts`, `utils/commands.ts` (20 entries), `utils/shortcuts.ts`, keys `command.*` (Zen and command palette): palette in the kit, commands as data with a right like the menu entries (K4), the planner registers its own

#### K5 · Split the schema (14)

* `enum Right` (enums.graphql) (GraphQL: types): core rights in the kit, the app registers its rights (the PHP side is done, K2b)
* `type PermissionMatrix` (types.graphql) (GraphQL: types): table in the kit, project rows as rows of an area
* `type ProjectRightRow` (types.graphql) (GraphQL: types): row per area role
* `Tools\Schema` (Backend: classes): split together with the schema (K5)
* `lang/*/graphql.php` (de, en) (Backend: language files): split with the schema
* `type AgentProjectResult` (agents.graphql) (GraphQL: types): area instead of project
* `type SetAgentProjectsResult` (agents.graphql) (GraphQL: types): area instead of project
* `type AgentLaunchProject` (agents.graphql) (GraphQL: types): area instead of project
* `type AgentLaunchConfig` (agents.graphql) (GraphQL: types): projects through the area contract
* `Mutation.updateUser` (mutations.graphql) (GraphQL: Query and Mutation): core fields in the kit, app fields as `extend type User` of the app
* `Mutation.deleteUser` (mutations.graphql) (GraphQL: Query and Mutation): core fields in the kit, app fields as `extend type User` of the app
* `Query.me` (queries.graphql) (GraphQL: Query and Mutation): core fields in the kit, app fields as `extend type User` of the app
* `Query.users` (queries.graphql) (GraphQL: Query and Mutation): core fields in the kit, app fields as `extend type User` of the app
* `type User` (types.graphql) (GraphQL: types): core fields in the kit, app fields as `extend type User` of the app

The cut through `type User` (Auftrag 126, K3a; the schema is unchanged until K5):

| Part | Fields |
|---|---|
| core: account | `id`, `name`, `email`, `role`, `activity`, `notifyByEmail`, `avatarUrl`, `createdAt`, `isAgent`, `apiTokens` |
| core: agents (already `extend type User` in `agents.graphql`) | `agent` |
| identity | `twoFactorConfirmed`, `hasPasskey`, `passkeys`, `approved`, `emailVerified` |
| app (becomes `extend type User` of the planner) | `projects`, `assignedTasks`, `openProposalsForMe` |

`Query.me`, `Query.users`, `Mutation.updateUser` and `Mutation.deleteUser` only return `User`, so they are core as soon as the type is split. `MemberCandidate` has no app field; the argument `projectId` of `Query.memberCandidates` stays for the clients.

#### K6 · Move (and split trash, mails, language files) (23)

* `Models\User` (Backend: classes): move the account; the trait `HasPlannerRelations` stays in the app (its place is decided with the move, the user model is set in `config/auth.php`)
* `Core\Agents\AgentInstructions` (Backend: classes): make the Markdown ↔ TipTap conversion a core service, or store instructions as Markdown
* `GraphQL\Mutations\TrashMutations` (Backend: classes): trash in core with registered kinds (project, task, document …)
* `GraphQL\Queries\Trash` (Backend: classes): trash in core with registered kinds (project, task, document …)
* `Providers\AppServiceProvider` (Backend: classes): core registrations into a provider of the kit, app part stays
* `Services\Deletion` (Backend: classes): trash in core with registered kinds
* `Services\TrashListing` (Backend: classes): trash in core with registered kinds
* `config/services.php` (Backend: config): mail in the kit, Claude API with the assistant
* `lang/*/console.php` (de, en) (Backend: language files): each command into the file of its part
* `lang/*/mail.php` (de, en) (Backend: language files): account mails in the kit, task mails in the app
* `lang/*/trash.php` (de, en) (Backend: language files): split with the trash
* `enum TrashItemType` (enums.graphql) (GraphQL: types): registered kinds
* `Mutation.restoreFromTrash` (mutations.graphql) (GraphQL: Query and Mutation): trash in core with registered kinds (project, task, document …)
* `Mutation.purgeFromTrash` (mutations.graphql) (GraphQL: Query and Mutation): trash in core with registered kinds (project, task, document …)
* `Mutation.emptyProjectTrash` (mutations.graphql) (GraphQL: Query and Mutation): trash in core with registered kinds (project, task, document …)
* `Query.trash` (queries.graphql) (GraphQL: Query and Mutation): trash in core with registered kinds (project, task, document …)
* `type TrashItem` (types.graphql) (GraphQL: types): registered kinds
* `type TrashChildCount` (types.graphql) (GraphQL: types): registered kinds
* `components/trash/List.vue` (Frontend: components): list with registered kinds
* `pages/trash.vue` (Frontend: pages): trash with registered kinds
* `trash.*` (37) (Frontend: language keys (de.json, en.json)): split with the trash
* `components/agent/ProjectList.vue` (Frontend: components): areas through the contract
* `components/agent/ProjectsSection.vue` (Frontend: components): areas through the contract

## Map

### Backend: classes

| Unit | Kind | Reason | Target in the kit | Coupling | Step |
|---|---|---|---|---|---|
| `Actions\Fortify\CreateNewUser` | identity | Fortify: registration, password, approval | `identity` module | `Models\User` | K6 |
| `Actions\Fortify\PasswordValidationRules` | identity | Fortify: registration, password, approval | `identity` module | – | K6 |
| `Actions\Fortify\RedirectIfTwoFactorEnabled` | identity | Fortify: registration, password, approval | `identity` module | – | K6 |
| `Actions\Fortify\ResetUserPassword` | identity | Fortify: registration, password, approval | `identity` module | `Models\User` | K6 |
| `Actions\Fortify\UpdateUserPassword` | identity | Fortify: registration, password, approval | `identity` module | `Models\User` | K6 |
| `Actions\Fortify\UpdateUserProfileInformation` | identity | Fortify: registration, password, approval | `identity` module | `Models\User` | K6 |
| `Actions\ReviewRegistration` | identity | Fortify: registration, password, approval | `identity` module | `Models\User` | K6 |
| `Assistant\AssistantError` | app | AI assistant for plans | – (stays in the planner) | – | – |
| `Assistant\AssistantLimits` | app | AI assistant for plans | – (stays in the planner) | – | – |
| `Assistant\AssistantPrompt` | app | AI assistant for plans | – (stays in the planner) | – | – |
| `Assistant\AssistantRequest` | app | AI assistant for plans | – (stays in the planner) | – | – |
| `Assistant\AssistantSchema` | app | AI assistant for plans | – (stays in the planner) | – | – |
| `Assistant\ClaudeClient` | app | AI assistant for plans | – (stays in the planner) | – | – |
| `Assistant\DraftProcessor` | app | AI assistant for plans | – (stays in the planner) | – | – |
| `Assistant\PlanAssistant` | app | AI assistant for plans | – (stays in the planner) | – | – |
| `Assistant\PlanChoices` | app | AI assistant for plans | – (stays in the planner) | – | – |
| `Assistant\PlanTargetKind` | app | AI assistant for plans | – (stays in the planner) | – | – |
| `Assistant\ToolBridge` | app | AI assistant for plans | – (stays in the planner) | – | – |
| `Casts\RichTextCast` | app | RichText of the planner | – (stays in the planner) | – | – |
| `Console\Commands\AssistantPing` | app | command for projects, plans, templates or the assistant | – (stays in the planner) | – | – |
| `Console\Commands\CheckLimits` | app | command for projects, plans, templates or the assistant | – (stays in the planner) | – | – |
| `Console\Commands\CreateAdmin` | core | accounts, roles, tokens on the console | `core` package | – | K6 |
| `Console\Commands\CreateAgent` | core | accounts, roles, tokens on the console | `core` package | – | K6 |
| `Console\Commands\CreateUser` | core | accounts, roles, tokens on the console | `core` package | – | K6 |
| `Console\Commands\McpUsage` | core | accounts, roles, tokens on the console | `core` package | – | K6 |
| `Console\Commands\PermissionsSyncDefaults` | core | accounts, roles, tokens on the console | `core` package | `Support\RightsDefaults` | K6 |
| `Console\Commands\PlanerAfterMove` | app | command for projects, plans, templates or the assistant | – (stays in the planner) | – | – |
| `Console\Commands\PlanerUser` | app | command for projects, plans, templates or the assistant | – (stays in the planner) | – | – |
| `Console\Commands\ProjectMember` | app | command for projects, plans, templates or the assistant | – (stays in the planner) | – | – |
| `Console\Commands\PruneUnverifiedUsers` | identity | account commands of the identity module | `identity` module | `Models\User` | K6 |
| `Console\Commands\SyncTemplates` | app | command for projects, plans, templates or the assistant | – (stays in the planner) | – | – |
| `Console\Commands\UserApprove` | identity | account commands of the identity module | `identity` module | – | K6 |
| `Console\Commands\UserDeactivate` | core | accounts, roles, tokens on the console | `core` package | `Services\UserDeactivation` | K6 |
| `Console\Commands\UserDelete` | core | accounts, roles, tokens on the console | `core` package | `Services\UserDeletion` | K6 |
| `Console\Commands\UserEmail` | core | accounts, roles, tokens on the console | `core` package | `Models\User` | K6 |
| `Console\Commands\UserPassword` | identity | account commands of the identity module | `identity` module | – | K6 |
| `Console\Commands\UserRole` | core | accounts, roles, tokens on the console | `core` package | `Enums\Right`, `Models\User`, `Support\ProjectHolders` | K6 |
| `Console\Commands\UserToken` | core | accounts, roles, tokens on the console | `core` package | – | K6 |
| `Console\Commands\UserTwoFactor` | identity | account commands of the identity module | `identity` module | `Models\User` | K6 |
| `Console\Concerns\AsksBeforeWriting` | core | helpers for all commands | `core` package | `Models\User` | K6 |
| `Console\Concerns\ManagesUserAccounts` | core | helpers for all commands | `core` package | `Models\User` | K6 |
| `Console\ConsoleLocale` | core | helpers for all commands | `core` package | – | K6 |
| `Core\Accounts\AccountHoldings` | core | contract: what the app holds for an account that is to be deleted (Auftrag 126, K3b) | `core` package | – | – |
| `Core\Accounts\AccountReferences` | core | save accounts and keep them locally (base package) | `core` package | – | – |
| `Core\Accounts\AccountsServiceProvider` | core | save accounts and keep them locally (base package) | `core` package | – | – |
| `Core\Accounts\AgentAccountCreated` | core | save accounts and keep them locally (base package) | `core` package | – | – |
| `Core\Accounts\AgentAccounts` | core | save accounts and keep them locally (base package) | `core` package | `Models\User` | K6 |
| `Core\Accounts\Console\AccountsRestore` | core | save accounts and keep them locally (base package) | `core` package | – | – |
| `Core\Accounts\Console\AccountsSave` | core | save accounts and keep them locally (base package) | `core` package | – | – |
| `Core\Accounts\Console\LocalLoadDump` | core | save accounts and keep them locally (base package) | `core` package | – | – |
| `Core\Accounts\Local\AccountSnapshots` | core | save accounts and keep them locally (base package) | `core` package | `Models\User` | K6 |
| `Core\Accounts\Local\AccountTables` | core | save accounts and keep them locally (base package) | `core` package | – | – |
| `Core\Accounts\Local\DumpLoader` | core | save accounts and keep them locally (base package) | `core` package | – | – |
| `Core\Accounts\Local\KeepLocalAccounts` | core | save accounts and keep them locally (base package) | `core` package | – | – |
| `Core\Accounts\Local\LocalOnly` | core | save accounts and keep them locally (base package) | `core` package | – | – |
| `Core\Accounts\Local\MariaDbDumpLoader` | core | save accounts and keep them locally (base package) | `core` package | – | – |
| `Core\Agents\AgentAdministration` | core | agent accounts; knows the areas of agents only through `Core\Agents\AgentAreas` | `core` package | `Models\User` | K6 |
| `Core\Agents\AgentAreas` | core | contract for the areas agents work in (Auftrag 125, K2c) | `core` package | – | – |
| `Core\Agents\AgentDirectory` | core | agent accounts; knows the areas of agents only through `Core\Agents\AgentAreas` | `core` package | `Models\User` | K6 |
| `Core\Agents\AgentInstructions` | mixed | agent instructions (core), but uses the RichText of the planner. Split: make the Markdown ↔ TipTap conversion a core service, or store instructions as Markdown | split | `Planer\RichText\MarkdownToTiptap`, `Planer\RichText\Mode`, `Planer\RichText\Profile`, `Planer\RichText\TiptapToMarkdown`, `Support\RichTextDocument` | K6 |
| `Core\Agents\AgentInstructionsRule` | core | agent accounts, templates, instructions (base package) | `core` package | – | – |
| `Core\Agents\AgentLaunchConfig` | core | agent accounts; knows the areas of agents only through `Core\Agents\AgentAreas` | `core` package | `Models\User` | K6 |
| `Core\Agents\AgentModelRule` | core | agent accounts, templates, instructions (base package) | `core` package | – | – |
| `Core\Agents\AgentPolicy` | core | agent accounts, templates, instructions (base package) | `core` package | `Models\User` | K6 |
| `Core\Agents\AgentProfile` | core | agent accounts, templates, instructions (base package) | `core` package | `Models\User` | K6 |
| `Core\Agents\AgentRefusal` | core | agent accounts, templates, instructions (base package) | `core` package | – | – |
| `Core\Agents\AgentSharedRules` | core | agent accounts, templates, instructions (base package) | `core` package | `Models\User` | K6 |
| `Core\Agents\AgentTemplate` | core | agent accounts, templates, instructions (base package) | `core` package | – | – |
| `Core\Agents\AgentsServiceProvider` | core | agent accounts, templates, instructions (base package) | `core` package | – | – |
| `Core\Agents\Console\SyncAgentTemplates` | core | agent accounts, templates, instructions (base package) | `core` package | – | – |
| `Core\Agents\GraphQL\AgentFields` | core | agent accounts; knows the areas of agents only through `Core\Agents\AgentAreas` | `core` package | `Models\User` | K6 |
| `Core\Agents\GraphQL\AgentMutations` | core | agent accounts, templates, instructions (base package) | `core` package | `Models\User` | K6 |
| `Core\Agents\GraphQL\AgentQueries` | core | agent accounts, templates, instructions (base package) | `core` package | `Models\User` | K6 |
| `Core\Agents\GraphQL\AgentTemplateFields` | core | agent accounts, templates, instructions (base package) | `core` package | – | – |
| `Core\Agents\ShippedAgentTemplates` | core | agent accounts, templates, instructions (base package) | `core` package | – | – |
| `Core\Identity\AuthorizationEligibility` | identity | sign-in service (OAuth 2.1, OIDC), already in `App\Core` | `identity` module | `Models\User` | K6 |
| `Core\Identity\GraphQL\CreateOAuthClient` | identity | sign-in service (OAuth 2.1, OIDC), already in `App\Core` | `identity` module | – | – |
| `Core\Identity\GraphQL\OAuthClients` | identity | sign-in service (OAuth 2.1, OIDC), already in `App\Core` | `identity` module | – | – |
| `Core\Identity\GraphQL\RevokeOAuthClient` | identity | sign-in service (OAuth 2.1, OIDC), already in `App\Core` | `identity` module | – | – |
| `Core\Identity\GraphQL\SelfRegistered` | identity | sign-in service (OAuth 2.1, OIDC), already in `App\Core` | `identity` module | – | – |
| `Core\Identity\Http\Controllers\ConsentController` | identity | sign-in service (OAuth 2.1, OIDC), already in `App\Core` | `identity` module | – | – |
| `Core\Identity\Http\Controllers\DiscoveryController` | identity | sign-in service (OAuth 2.1, OIDC), already in `App\Core` | `identity` module | – | – |
| `Core\Identity\Http\Controllers\JwksController` | identity | sign-in service (OAuth 2.1, OIDC), already in `App\Core` | `identity` module | – | – |
| `Core\Identity\Http\Controllers\UserInfoController` | identity | sign-in service (OAuth 2.1, OIDC), already in `App\Core` | `identity` module | – | – |
| `Core\Identity\Http\Middleware\EnsureMayAuthorize` | identity | sign-in service (OAuth 2.1, OIDC), already in `App\Core` | `identity` module | `Models\User` | K6 |
| `Core\Identity\Http\Middleware\EnsureStrongAuthenticationForOAuth` | identity | sign-in service (OAuth 2.1, OIDC), already in `App\Core` | `identity` module | `Models\User` | K6 |
| `Core\Identity\Http\Middleware\RefuseUnsupportedGrants` | identity | sign-in service (OAuth 2.1, OIDC), already in `App\Core` | `identity` module | – | – |
| `Core\Identity\Http\Middleware\RememberAuthorizationClaims` | identity | sign-in service (OAuth 2.1, OIDC), already in `App\Core` | `identity` module | – | – |
| `Core\Identity\IdentityServiceProvider` | identity | sign-in service (OAuth 2.1, OIDC), already in `App\Core` | `identity` module | – | – |
| `Core\Identity\OAuthClients` | identity | sign-in service (OAuth 2.1, OIDC), already in `App\Core` | `identity` module | `Models\User` | K6 |
| `Core\Identity\OAuthTokens` | identity | sign-in service (OAuth 2.1, OIDC), already in `App\Core` | `identity` module | – | – |
| `Core\Identity\OAuthUser` | identity | sign-in service (OAuth 2.1, OIDC), already in `App\Core` | `identity` module | – | – |
| `Core\Identity\Oidc\AuthorizationClaims` | identity | sign-in service (OAuth 2.1, OIDC), already in `App\Core` | `identity` module | – | – |
| `Core\Identity\Oidc\IdTokenResponse` | identity | sign-in service (OAuth 2.1, OIDC), already in `App\Core` | `identity` module | – | – |
| `Core\Identity\Oidc\OidcAuthCodeGrant` | identity | sign-in service (OAuth 2.1, OIDC), already in `App\Core` | `identity` module | – | – |
| `Core\Identity\Oidc\OidcKeys` | identity | sign-in service (OAuth 2.1, OIDC), already in `App\Core` | `identity` module | – | – |
| `Core\Identity\Oidc\RotatingRefreshTokenGrant` | identity | sign-in service (OAuth 2.1, OIDC), already in `App\Core` | `identity` module | – | – |
| `Core\Identity\Oidc\UserClaims` | identity | sign-in service (OAuth 2.1, OIDC), already in `App\Core` | `identity` module | – | – |
| `Core\Identity\Policies\OAuthClientPolicy` | identity | sign-in service (OAuth 2.1, OIDC), already in `App\Core` | `identity` module | `Models\User` | K6 |
| `Core\Pdf\Letterhead` | core | PDF frame, letterhead (base package) | `core` package | – | – |
| `Core\Pdf\LetterheadRejected` | core | PDF frame, letterhead (base package) | `core` package | – | – |
| `Core\Pdf\LetterheadUpload` | core | PDF frame, letterhead (base package) | `core` package | – | – |
| `Core\Pdf\PageLayout` | core | PDF frame, letterhead (base package) | `core` package | – | – |
| `Core\Pdf\PdfFonts` | core | PDF frame, letterhead (base package) | `core` package | – | – |
| `Core\Pdf\PdfFrame` | core | PDF frame, letterhead (base package) | `core` package | – | – |
| `Core\Pdf\PdfFrameSettings` | core | PDF frame, letterhead (base package) | `core` package | – | – |
| `Core\Pdf\PdfOptions` | core | PDF frame, letterhead (base package) | `core` package | – | – |
| `Core\Rights\AreaDirectory` | core | contract: finds an area and its members (Auftrag 126, K3a) | `core` package | – | – |
| `Core\Rights\CoreRight` | core | the rights of the base (base package) | `core` package | – | – |
| `Core\Rights\CoreRightsDefaults` | core | standard functions made only of rights of the base (base package) | `core` package | – | – |
| `Core\Rights\DefaultsAddMissing` | core | add missing default rights (base package) | `core` package | – | – |
| `Core\Rights\InRightsScope` | core | contract: lives in an area (base package) | `core` package | – | – |
| `Core\Rights\RegisteredRight` | core | contract of a right: scope, archive, agents, text (base package) | `core` package | – | – |
| `Core\Rights\RightsCatalog` | core | all rights of the base and the app, in order (base package) | `core` package | – | – |
| `Core\Rights\RightsScope` | core | contract of an area: kind, id, role of a person, archived (base package) | `core` package | – | – |
| `Enums\DocumentAccess` | app | domain term (status, document, idea, label, release) | – (stays in the planner) | – | – |
| `Enums\DocumentKind` | app | domain term (status, document, idea, label, release) | – (stays in the planner) | – | – |
| `Enums\DocumentShareAccess` | app | domain term (status, document, idea, label, release) | – (stays in the planner) | – | – |
| `Enums\IdeaKind` | app | domain term (status, document, idea, label, release) | – (stays in the planner) | – | – |
| `Enums\IdeaState` | app | domain term (status, document, idea, label, release) | – (stays in the planner) | – | – |
| `Enums\InvoiceStatus` | app | billing (optional module) | billing module (later) | – | – |
| `Enums\ItemStatus` | app | domain term (status, document, idea, label, release) | – (stays in the planner) | – | – |
| `Enums\LabelColor` | app | domain term (status, document, idea, label, release) | – (stays in the planner) | – | – |
| `Enums\Locale` | core | language, system role, activity | `core` package | – | K6 |
| `Enums\ProjectRole` | core | shipped roles in an area; a project is one kind of area (`RightsScope`) | `core` package | – | K6 |
| `Enums\ReleaseStatus` | app | domain term (status, document, idea, label, release) | – (stays in the planner) | – | – |
| `Enums\Right` | app | the rights of the planner, registered through `Support\PlannerRights` | – (stays in the planner) | – | – |
| `Enums\TaskStatus` | app | domain term (status, document, idea, label, release) | – (stays in the planner) | – | – |
| `Enums\TwoFactorAction` | identity | 2FA | `identity` module | – | K6 |
| `Enums\UserActivity` | core | language, system role, activity | `core` package | – | K6 |
| `Enums\UserRole` | core | language, system role, activity | `core` package | – | K6 |
| `GraphQL\Billing\BillingSettingsMutations` | app | billing (optional module) | billing module (later) | – | – |
| `GraphQL\Billing\CustomerMutations` | app | billing (optional module) | billing module (later) | – | – |
| `GraphQL\Billing\CustomerQueries` | app | billing (optional module) | billing module (later) | – | – |
| `GraphQL\Billing\InvoiceMutations` | app | billing (optional module) | billing module (later) | – | – |
| `GraphQL\Billing\InvoiceQueries` | app | billing (optional module) | billing module (later) | – | – |
| `GraphQL\Billing\PdfFrameMutations` | app | billing (optional module) | billing module (later) | – | – |
| `GraphQL\Builders\IdeaBuilder` | app | resolver for projects, plans, tasks, documents, ideas, templates | – (stays in the planner) | – | – |
| `GraphQL\Builders\TodoBuilder` | app | resolver for projects, plans, tasks, documents, ideas, templates | – (stays in the planner) | – | – |
| `GraphQL\Concerns\ConfirmsPassword` | core | GraphQL helpers for all resolvers | `core` package | – | K6 |
| `GraphQL\Concerns\ResolvesViewer` | core | GraphQL helpers for all resolvers | `core` package | `Models\User` | K6 |
| `GraphQL\Directives\FilterDirective` | core | GraphQL helpers for all resolvers | `core` package | – | K6 |
| `GraphQL\Errors\BillingRefusal` | app | billing (optional module) | billing module (later) | – | – |
| `GraphQL\Errors\DocumentConflict` | app | resolver for projects, plans, tasks, documents, ideas, templates | – (stays in the planner) | – | – |
| `GraphQL\Errors\MembershipRefusal` | app | resolver for projects, plans, tasks, documents, ideas, templates | – (stays in the planner) | – | – |
| `GraphQL\Errors\AccountRefusal` | core | why an account is not deactivated (Auftrag 111) | `core` package | – | K6 |
| `GraphQL\Errors\OrderRefused` | app | resolver for projects, plans, tasks, documents, ideas, templates | – (stays in the planner) | – | – |
| `GraphQL\Errors\TranslatedRefusalHandler` | core | GraphQL helpers for all resolvers | `core` package | – | K6 |
| `GraphQL\Mutations\AddComment` | app | resolver for projects, plans, tasks, documents, ideas, templates | – (stays in the planner) | – | – |
| `GraphQL\Mutations\AiContextMutations` | app | resolver for projects, plans, tasks, documents, ideas, templates | – (stays in the planner) | – | – |
| `GraphQL\Mutations\ApplyTemplateLabels` | app | resolver for projects, plans, tasks, documents, ideas, templates | – (stays in the planner) | – | – |
| `GraphQL\Mutations\ApproveUser` | identity | approval and 2FA of accounts | `identity` module | `Models\User` | K6 |
| `GraphQL\Mutations\UpdateUser` | core | changes an account; a new role under the lock of `AccountChange` (Auftrag 173) | `core` package | `Models\User`, `Rules\KeepsProjectHolders` | K6 |
| `GraphQL\Mutations\UserDeactivationMutations` | core | deactivates and reactivates a person (Auftrag 111) | `core` package | `Models\User` | K6 |
| `GraphQL\Mutations\ArchiveProject` | app | resolver for projects, plans, tasks, documents, ideas, templates | – (stays in the planner) | – | – |
| `GraphQL\Mutations\AssignTask` | app | resolver for projects, plans, tasks, documents, ideas, templates | – (stays in the planner) | – | – |
| `GraphQL\Mutations\CreateAgentToken` | core | accounts, tokens, roles, settings | `core` package | `Models\User` | K6 |
| `GraphQL\Mutations\CreateApiToken` | core | accounts, tokens, roles, settings | `core` package | – | K6 |
| `GraphQL\Mutations\CreateProject` | app | resolver for projects, plans, tasks, documents, ideas, templates | – (stays in the planner) | – | – |
| `GraphQL\Mutations\CreateTask` | app | resolver for projects, plans, tasks, documents, ideas, templates | – (stays in the planner) | – | – |
| `GraphQL\Mutations\CreateUser` | core | accounts, tokens, roles, settings | `core` package | `Models\User` | K6 |
| `GraphQL\Mutations\DeleteApiToken` | core | accounts, tokens, roles, settings | `core` package | – | K6 |
| `GraphQL\Mutations\DeleteComment` | app | resolver for projects, plans, tasks, documents, ideas, templates | – (stays in the planner) | – | – |
| `GraphQL\Mutations\DeleteItem` | app | resolver for projects, plans, tasks, documents, ideas, templates | – (stays in the planner) | – | – |
| `GraphQL\Mutations\DeleteMilestone` | app | resolver for projects, plans, tasks, documents, ideas, templates | – (stays in the planner) | – | – |
| `GraphQL\Mutations\DeleteProject` | app | resolver for projects, plans, tasks, documents, ideas, templates | – (stays in the planner) | – | – |
| `GraphQL\Mutations\DeleteTask` | app | resolver for projects, plans, tasks, documents, ideas, templates | – (stays in the planner) | – | – |
| `GraphQL\Mutations\DeleteTemplate` | app | resolver for projects, plans, tasks, documents, ideas, templates | – (stays in the planner) | – | – |
| `GraphQL\Mutations\DeleteTodo` | app | resolver for projects, plans, tasks, documents, ideas, templates | – (stays in the planner) | – | – |
| `GraphQL\Mutations\DeleteUser` | core | deletes an account through `Services\UserDeletion` (Auftrag 173) | `core` package | `Models\User` | K6 |
| `GraphQL\Mutations\DeleteUserAvatar` | core | accounts, tokens, roles, settings | `core` package | `Models\User` | K6 |
| `GraphQL\Mutations\DocumentMutations` | app | resolver for projects, plans, tasks, documents, ideas, templates | – (stays in the planner) | – | – |
| `GraphQL\Mutations\DraftPlan` | app | resolver for projects, plans, tasks, documents, ideas, templates | – (stays in the planner) | – | – |
| `GraphQL\Mutations\DuplicateTemplate` | app | resolver for projects, plans, tasks, documents, ideas, templates | – (stays in the planner) | – | – |
| `GraphQL\Mutations\IdeaMutations` | app | resolver for projects, plans, tasks, documents, ideas, templates | – (stays in the planner) | – | – |
| `GraphQL\Mutations\ImportPlan` | app | resolver for projects, plans, tasks, documents, ideas, templates | – (stays in the planner) | – | – |
| `GraphQL\Mutations\ManageRoleFunctions` | core | accounts, tokens, roles, settings | `core` package | – | K6 |
| `GraphQL\Mutations\ManageRoles` | core | accounts, tokens, roles, settings | `core` package | – | K6 |
| `GraphQL\Mutations\MoveMilestone` | app | resolver for projects, plans, tasks, documents, ideas, templates | – (stays in the planner) | – | – |
| `GraphQL\Mutations\MoveTask` | app | resolver for projects, plans, tasks, documents, ideas, templates | – (stays in the planner) | – | – |
| `GraphQL\Mutations\MoveTaskInTodo` | app | resolver for projects, plans, tasks, documents, ideas, templates | – (stays in the planner) | – | – |
| `GraphQL\Mutations\MoveTaskToTodo` | app | resolver for projects, plans, tasks, documents, ideas, templates | – (stays in the planner) | – | – |
| `GraphQL\Mutations\MoveTodo` | app | resolver for projects, plans, tasks, documents, ideas, templates | – (stays in the planner) | – | – |
| `GraphQL\Mutations\ProjectWebhookMutations` | app | resolver for projects, plans, tasks, documents, ideas, templates | – (stays in the planner) | – | – |
| `GraphQL\Mutations\RejectUser` | identity | approval and 2FA of accounts | `identity` module | `Models\User` | K6 |
| `GraphQL\Mutations\RemoveProjectMember` | app | resolver for projects, plans, tasks, documents, ideas, templates | – (stays in the planner) | – | – |
| `GraphQL\Mutations\ReorderSiblings` | app | resolver for projects, plans, tasks, documents, ideas, templates | – (stays in the planner) | – | – |
| `GraphQL\Mutations\ResetUserTwoFactor` | identity | approval and 2FA of accounts | `identity` module | `Models\User` | K6 |
| `GraphQL\Mutations\RevokeAgentToken` | core | accounts, tokens, roles, settings | `core` package | `Models\User` | K6 |
| `GraphQL\Mutations\SaveTemplate` | app | resolver for projects, plans, tasks, documents, ideas, templates | – (stays in the planner) | – | – |
| `GraphQL\Mutations\SetProjectCreatorRole` | core | the role of whoever creates an area; asks for the right to delete it through `Core\Rights\RightsCatalog` | `core` package | – | K6 |
| `GraphQL\Mutations\SetProjectMember` | app | resolver for projects, plans, tasks, documents, ideas, templates | – (stays in the planner) | – | – |
| `GraphQL\Mutations\SetTaskLabels` | app | resolver for projects, plans, tasks, documents, ideas, templates | – (stays in the planner) | – | – |
| `GraphQL\Mutations\SortMilestones` | app | resolver for projects, plans, tasks, documents, ideas, templates | – (stays in the planner) | – | – |
| `GraphQL\Mutations\TaskCommits` | app | resolver for projects, plans, tasks, documents, ideas, templates | – (stays in the planner) | – | – |
| `GraphQL\Mutations\TemplateFromPlan` | app | resolver for projects, plans, tasks, documents, ideas, templates | – (stays in the planner) | – | – |
| `GraphQL\Mutations\TrashMutations` | mixed | trash: flow is core, contents are app. Split: trash in core with registered kinds (project, task, document …) | split | `Models\Project`, `Services\Deletion`, `Services\TrashListing` | K6 |
| `GraphQL\Mutations\UpdateAppSettings` | core | accounts, tokens, roles, settings | `core` package | – | K6 |
| `GraphQL\Mutations\UpdateMyAvatar` | core | accounts, tokens, roles, settings | `core` package | `Models\User` | K6 |
| `GraphQL\Mutations\UpdateMyNotifications` | core | accounts, tokens, roles, settings | `core` package | `Models\User` | K6 |
| `GraphQL\Mutations\UpdateProjectLabels` | app | resolver for projects, plans, tasks, documents, ideas, templates | – (stays in the planner) | – | – |
| `GraphQL\Queries\AppSettings` | core | accounts, tokens, roles, settings | `core` package | – | K6 |
| `GraphQL\Queries\Dashboard` | app | resolver for projects, plans, tasks, documents, ideas, templates | – (stays in the planner) | – | – |
| `GraphQL\Queries\DocumentQueries` | app | resolver for projects, plans, tasks, documents, ideas, templates | – (stays in the planner) | – | – |
| `GraphQL\Queries\ExportPlan` | app | resolver for projects, plans, tasks, documents, ideas, templates | – (stays in the planner) | – | – |
| `GraphQL\Queries\IdeaFilterOptions` | app | resolver for projects, plans, tasks, documents, ideas, templates | – (stays in the planner) | – | – |
| `GraphQL\Queries\IdeaQuery` | app | resolver for projects, plans, tasks, documents, ideas, templates | – (stays in the planner) | – | – |
| `GraphQL\Queries\Kanban` | app | resolver for projects, plans, tasks, documents, ideas, templates | – (stays in the planner) | – | – |
| `GraphQL\Queries\MemberCandidates` | core | people for an area, which it knows only through `Core\Rights\AreaDirectory` | `core` package | `Models\User` | K6 |
| `GraphQL\Queries\MilestoneVersionOrderPlan` | app | resolver for projects, plans, tasks, documents, ideas, templates | – (stays in the planner) | – | – |
| `GraphQL\Queries\PermissionMatrixQuery` | core | table role × right | `core` package | – | K6 |
| `GraphQL\Queries\ProjectStatistics` | app | resolver for projects, plans, tasks, documents, ideas, templates | – (stays in the planner) | – | – |
| `GraphQL\Queries\RightsOfScope` | core | rights of the person, in an area through `RightsScope` | `core` package | – | K6 |
| `GraphQL\Queries\RoleFunctions` | core | accounts, tokens, roles, settings | `core` package | – | K6 |
| `GraphQL\Queries\Roles` | core | accounts, tokens, roles, settings | `core` package | – | K6 |
| `GraphQL\Queries\Templates` | app | resolver for projects, plans, tasks, documents, ideas, templates | – (stays in the planner) | – | – |
| `GraphQL\Queries\Trash` | mixed | trash: flow is core, contents are app. Split: trash in core with registered kinds (project, task, document …) | split | `Enums\Right`, `Models\Project`, `Services\TrashListing` | K6 |
| `GraphQL\Queries\ViewerRights` | core | rights of the person, in an area through `RightsScope` | `core` package | – | K6 |
| `GraphQL\Resolvers\CommentViewerCan` | app | resolver for projects, plans, tasks, documents, ideas, templates | – (stays in the planner) | – | – |
| `GraphQL\Resolvers\DocumentFields` | app | resolver for projects, plans, tasks, documents, ideas, templates | – (stays in the planner) | – | – |
| `GraphQL\Resolvers\DocumentVersionFields` | app | resolver for projects, plans, tasks, documents, ideas, templates | – (stays in the planner) | – | – |
| `GraphQL\Resolvers\IdeaProposalFields` | app | resolver for projects, plans, tasks, documents, ideas, templates | – (stays in the planner) | – | – |
| `GraphQL\Resolvers\IdeaViewerCan` | app | resolver for projects, plans, tasks, documents, ideas, templates | – (stays in the planner) | – | – |
| `GraphQL\Resolvers\LabelText` | app | resolver for projects, plans, tasks, documents, ideas, templates | – (stays in the planner) | – | – |
| `GraphQL\Resolvers\Progress` | app | resolver for projects, plans, tasks, documents, ideas, templates | – (stays in the planner) | – | – |
| `GraphQL\Resolvers\ProgressBatchLoader` | app | resolver for projects, plans, tasks, documents, ideas, templates | – (stays in the planner) | – | – |
| `GraphQL\Resolvers\ProjectCountsBatchLoader` | app | resolver for projects, plans, tasks, documents, ideas, templates | – (stays in the planner) | – | – |
| `GraphQL\Resolvers\ProjectMembers` | app | resolver for projects, plans, tasks, documents, ideas, templates | – (stays in the planner) | – | – |
| `GraphQL\Resolvers\ProjectViewerRights` | core | rights of the person, in an area through `RightsScope` | `core` package | – | K6 |
| `GraphQL\Resolvers\ProjectWebhookField` | app | resolver for projects, plans, tasks, documents, ideas, templates | – (stays in the planner) | – | – |
| `GraphQL\Resolvers\TaskViewerCan` | app | resolver for projects, plans, tasks, documents, ideas, templates | – (stays in the planner) | – | – |
| `GraphQL\Resolvers\TemplateFile` | app | resolver for projects, plans, tasks, documents, ideas, templates | – (stays in the planner) | – | – |
| `GraphQL\Resolvers\TemplateText` | app | resolver for projects, plans, tasks, documents, ideas, templates | – (stays in the planner) | – | – |
| `GraphQL\Resolvers\TemplateViewerCan` | app | resolver for projects, plans, tasks, documents, ideas, templates | – (stays in the planner) | – | – |
| `GraphQL\Resolvers\UserProjects` | app | resolver for projects, plans, tasks, documents, ideas, templates | – (stays in the planner) | – | – |
| `GraphQL\Resolvers\UserSecurity` | identity | security state of an account | `identity` module | `Models\User` | K6 |
| `GraphQL\Resolvers\UserTasks` | app | resolver for projects, plans, tasks, documents, ideas, templates | – (stays in the planner) | – | – |
| `GraphQL\Resolvers\ViewerRole` | core | accounts, tokens, roles, settings | `core` package | `Models\Project` | K6 |
| `GraphQL\Scalars\DateTime` | core | GraphQL helpers for all resolvers | `core` package | – | K6 |
| `GraphQL\Scalars\RichText` | app | resolver for projects, plans, tasks, documents, ideas, templates | – (stays in the planner) | – | – |
| `GraphQL\Validators\BillingSettingsInputValidator` | app | billing (optional module) | billing module (later) | – | – |
| `GraphQL\Validators\CustomerInputValidator` | app | billing (optional module) | billing module (later) | – | – |
| `GraphQL\Validators\Mutation\DeleteUserValidator` | core | accounts, tokens, roles, settings | `core` package | `Models\User`, `Rules\KeepsProjectHolders` | K6 |
| `GraphQL\Validators\Mutation\UpdateMyAvatarValidator` | core | accounts, tokens, roles, settings | `core` package | – | K6 |
| `GraphQL\Validators\Mutation\UpdateUserValidator` | core | accounts, tokens, roles, settings | `core` package | `Models\User`, `Rules\KeepsProjectHolders`, `Rules\NoBillingForAgents` | K6 |
| `GraphQL\Validators\PdfFrameInputValidator` | core | PDF frame | `core` package | – | K6 |
| `Http\Controllers\Auth\AcceptInvitationController` | identity | registration, invitation, email verification | `identity` module | `Models\User` | K6 |
| `Http\Controllers\Auth\EmailVerificationController` | identity | registration, invitation, email verification | `identity` module | `Models\User` | K6 |
| `Http\Controllers\Auth\RegisterController` | identity | registration, invitation, email verification | `identity` module | `Models\User` | K6 |
| `Http\Controllers\Controller` | core | base controller, status | `core` package | – | K6 |
| `Http\Controllers\StatusController` | core | base controller, status | `core` package | – | K6 |
| `Http\Middleware\AuthenticateMcp` | core | MCP token, agents, language | `core` package | `Models\User` | K6 |
| `Http\Middleware\EnsureApproved` | identity | approval, verification, strong authentication | `identity` module | `Models\User` | K6 |
| `Http\Middleware\EnsureEmailVerified` | identity | approval, verification, strong authentication | `identity` module | `Models\User` | K6 |
| `Http\Middleware\EnsureMcpToken` | core | MCP token, agents, language | `core` package | – | K6 |
| `Http\Middleware\EnsureNotAgent` | core | MCP token, agents, language | `core` package | `Models\User` | K6 |
| `Http\Middleware\EndDeactivatedSession` | core | deactivated accounts (Auftrag 111) | `core` package | `Models\User` | K6 |
| `Http\Middleware\EnsureStrongAuthentication` | identity | approval, verification, strong authentication | `identity` module | `Models\User` | K6 |
| `Http\Middleware\ProtectAccountSecurityRoutes` | identity | approval, verification, strong authentication | `identity` module | `Models\User` | K6 |
| `Http\Middleware\RedirectIfStronglyAuthenticated` | identity | approval, verification, strong authentication | `identity` module | – | K6 |
| `Http\Middleware\SetLocaleFromRequest` | core | MCP token, agents, language | `core` package | – | K6 |
| `Http\Responses\NeutralPasswordResetLinkResponse` | identity | password reset without hinting at accounts | `identity` module | – | K6 |
| `Jobs\SendPlanerWebhook` | app | webhook of the plan | – (stays in the planner) | – | – |
| `Listeners\ConfirmPasswordOnLogin` | identity | sign-in and security | `identity` module | – | K6 |
| `Listeners\MarkSessionAsStrong` | identity | sign-in and security | `identity` module | `Models\User` | K6 |
| `Listeners\NotifyAdminsOfPendingUser` | identity | sign-in and security | `identity` module | `Models\User` | K6 |
| `Listeners\NotifyOfSecurityChange` | identity | sign-in and security | `identity` module | `Models\User` | K6 |
| `Listeners\RefuseAgentLogin` | core | agent accounts | `core` package | `Models\User` | K6 |
| `Listeners\RefuseDeactivatedLogin` | core | deactivated accounts (Auftrag 111) | `core` package | `Models\User` | K6 |
| `Listeners\RevokeStrongSessionWithoutFactor` | identity | sign-in and security | `identity` module | `Models\User` | K6 |
| `Listeners\SkipMailForAgents` | core | agent accounts | `core` package | `Models\User` | K6 |
| `Listeners\SkipDeactivatedRecipients` | core | deactivated accounts (Auftrag 111) | `core` package | `Models\User` | K6 |
| `Mcp\ServerInstructions` | mixed | MCP server: framework plus text and tools of the planner. Split: server in the kit, the app registers name, instructions and tools | split | `Models\User` | K4 |
| `Mcp\Servers\MolloPlanerServer` | mixed | MCP server: framework plus text and tools of the planner. Split: server in the kit, the app registers name, instructions and tools | split | `Mcp\ServerInstructions`, `Models\User`, `Tools\ToolRegistry` | K4 |
| `Mcp\ToolAdapter` | core | MCP framework | `core` package | `Models\User` | K6 |
| `Mcp\ToolUsage` | core | MCP framework | `core` package | – | K6 |
| `Models\AppSetting` | core | roles, functions, app settings | `core` package | – | K6 |
| `Models\BillingSetting` | app | billing (optional module) | billing module (later) | – | – |
| `Models\Comment` | app | domain model | – (stays in the planner) | – | – |
| `Models\Concerns\DerivesProject` | app | domain model | – (stays in the planner) | – | – |
| `Models\Concerns\HasPlannerRelations` | app | relations of an account to the planner (Auftrag 126, K3a) | – (stays in the planner) | – | – |
| `Models\Concerns\HasRole` | core | role and creator | `core` package | – | K6 |
| `Models\Concerns\RecordsCreator` | core | role and creator | `core` package | – | K6 |
| `Models\Concerns\VisibleToViewer` | core | read scope of an area and what lives in it; the path to the area is in the model | `core` package | `Models\User` | K6 |
| `Models\Contracts\BelongsToProject` | app | domain model | – (stays in the planner) | – | – |
| `Models\Customer` | app | billing (optional module) | billing module (later) | – | – |
| `Models\Document` | app | domain model | – (stays in the planner) | – | – |
| `Models\DocumentShare` | app | domain model | – (stays in the planner) | – | – |
| `Models\DocumentVersion` | app | domain model | – (stays in the planner) | – | – |
| `Models\Idea` | app | domain model | – (stays in the planner) | – | – |
| `Models\Invoice` | app | billing (optional module) | billing module (later) | – | – |
| `Models\InvoiceItem` | app | billing (optional module) | billing module (later) | – | – |
| `Models\Label` | app | domain model | – (stays in the planner) | – | – |
| `Models\Milestone` | app | domain model | – (stays in the planner) | – | – |
| `Models\Project` | app | domain model | – (stays in the planner) | – | – |
| `Models\ProjectAiContext` | app | domain model | – (stays in the planner) | – | – |
| `Models\ProjectMember` | app | domain model | – (stays in the planner) | – | – |
| `Models\ProjectWebhook` | app | domain model | – (stays in the planner) | – | – |
| `Models\Role` | core | roles, functions, app settings | `core` package | – | K6 |
| `Models\RoleFunction` | core | roles, functions, app settings | `core` package | – | K6 |
| `Models\Task` | app | domain model | – (stays in the planner) | – | – |
| `Models\TaskCommit` | app | domain model | – (stays in the planner) | – | – |
| `Models\Template` | app | domain model | – (stays in the planner) | – | – |
| `Models\Todo` | app | domain model | – (stays in the planner) | – | – |
| `Models\User` | mixed | account (core); the relations of the planner come from the trait `Models\Concerns\HasPlannerRelations` (K3a). Split done, the class moves with K6 | split | `Models\Concerns\HasPlannerRelations` | K6 |
| `Notifications\AccountApproved` | identity | mails about account and security | `identity` module | – | K6 |
| `Notifications\AccountRejected` | identity | mails about account and security | `identity` module | – | K6 |
| `Notifications\AgentAccessChange` | core | invitation, agent access | `core` package | – | K6 |
| `Notifications\RegistrationForExistingAddress` | identity | mails about account and security | `identity` module | – | K6 |
| `Notifications\ResetPasswordNotification` | identity | mails about account and security | `identity` module | – | K6 |
| `Notifications\SecurityChange` | identity | mails about account and security | `identity` module | – | K6 |
| `Notifications\TaskAssigned` | app | mails about tasks | – (stays in the planner) | – | – |
| `Notifications\TaskCommented` | app | mails about tasks | – (stays in the planner) | – | – |
| `Notifications\TaskNotification` | app | mails about tasks | – (stays in the planner) | – | – |
| `Notifications\UserAwaitingApproval` | identity | mails about account and security | `identity` module | – | K6 |
| `Notifications\UserInvited` | core | invitation, agent access | `core` package | – | K6 |
| `Notifications\VerifyRegistrationEmail` | identity | mails about account and security | `identity` module | – | K6 |
| `Observers\CommentObserver` | app | status and revision of the plan | – (stays in the planner) | – | – |
| `Observers\Concerns\TouchesPlanerRevision` | app | status and revision of the plan | – (stays in the planner) | – | – |
| `Observers\MilestoneObserver` | app | status and revision of the plan | – (stays in the planner) | – | – |
| `Observers\ProjectObserver` | app | status and revision of the plan | – (stays in the planner) | – | – |
| `Observers\TaskObserver` | app | status and revision of the plan | – (stays in the planner) | – | – |
| `Observers\TodoObserver` | app | status and revision of the plan | – (stays in the planner) | – | – |
| `Observers\UserObserver` | core | account events: avatar and tokens go with the account | `core` package | `Models\User` | K6 |
| `Planer\Canonical` | app | planner format, import, export, RichText | – (stays in the planner) | – | – |
| `Planer\Export` | app | planner format, import, export, RichText | – (stays in the planner) | – | – |
| `Planer\ExportFilter` | app | planner format, import, export, RichText | – (stays in the planner) | – | – |
| `Planer\IdeaDraft` | app | planner format, import, export, RichText | – (stays in the planner) | – | – |
| `Planer\Import` | app | planner format, import, export, RichText | – (stays in the planner) | – | – |
| `Planer\ImportMode` | app | planner format, import, export, RichText | – (stays in the planner) | – | – |
| `Planer\ImportResult` | app | planner format, import, export, RichText | – (stays in the planner) | – | – |
| `Planer\LimitCheck` | app | planner format, import, export, RichText | – (stays in the planner) | – | – |
| `Planer\PlanView` | app | planner format, import, export, RichText | – (stays in the planner) | – | – |
| `Planer\PlanerLimits` | app | planner format, import, export, RichText | – (stays in the planner) | – | – |
| `Planer\PlanerRevision` | app | planner format, import, export, RichText | – (stays in the planner) | – | – |
| `Planer\RichText\DoubleTildeDelimiterProcessor` | app | planner format, import, export, RichText | – (stays in the planner) | – | – |
| `Planer\RichText\InvalidMarkdown` | app | planner format, import, export, RichText | – (stays in the planner) | – | – |
| `Planer\RichText\MarkdownToTiptap` | app | planner format, import, export, RichText | – (stays in the planner) | – | – |
| `Planer\RichText\Mode` | app | planner format, import, export, RichText | – (stays in the planner) | – | – |
| `Planer\RichText\Profile` | app | planner format, import, export, RichText | – (stays in the planner) | – | – |
| `Planer\RichText\Result` | app | planner format, import, export, RichText | – (stays in the planner) | – | – |
| `Planer\RichText\TiptapToMarkdown` | app | planner format, import, export, RichText | – (stays in the planner) | – | – |
| `Planer\RichText\Warning` | app | planner format, import, export, RichText | – (stays in the planner) | – | – |
| `Planer\TemplateContent` | app | planner format, import, export, RichText | – (stays in the planner) | – | – |
| `Planer\TemplateSync` | app | planner format, import, export, RichText | – (stays in the planner) | – | – |
| `Planer\Validator` | app | planner format, import, export, RichText | – (stays in the planner) | – | – |
| `Policies\BillingPolicy` | app | billing (optional module) | billing module (later) | – | – |
| `Policies\CommentPolicy` | app | policy of a domain model | – (stays in the planner) | – | – |
| `Policies\Concerns\ChecksProjectAbilities` | core | rights check through `RightsScope` and `InRightsScope` | `core` package | `Models\User` | K6 |
| `Policies\DocumentPolicy` | app | policy of a domain model | – (stays in the planner) | – | – |
| `Policies\IdeaPolicy` | app | policy of a domain model | – (stays in the planner) | – | – |
| `Policies\MilestonePolicy` | app | policy of a domain model | – (stays in the planner) | – | – |
| `Policies\ProjectPolicy` | app | policy of a domain model | – (stays in the planner) | – | – |
| `Policies\TaskPolicy` | app | policy of a domain model | – (stays in the planner) | – | – |
| `Policies\TemplatePolicy` | app | policy of a domain model | – (stays in the planner) | – | – |
| `Policies\TodoPolicy` | app | policy of a domain model | – (stays in the planner) | – | – |
| `Policies\UserPolicy` | core | manage accounts | `core` package | `Models\User` | K6 |
| `Providers\AppServiceProvider` | mixed | registers core and app. Split: core registrations into a provider of the kit, app part stays | split | `Planer\PlanerRevision`, `Services\Billing\InvoicePdf`, `Services\Billing\InvoicePdfRenderer`, `Services\DocumentAccessService`, `Services\TaskNotifier` | K6 |
| `Providers\FortifyServiceProvider` | identity | Fortify | `identity` module | – | K6 |
| `Rules\DescriptionRule` | app | rule for domain content | – (stays in the planner) | – | – |
| `Rules\DocumentContentRule` | app | rule for domain content | – (stays in the planner) | – | – |
| `Rules\FontAwesomeIconRule` | core | rule for accounts or icons | `core` package | – | K6 |
| `Rules\KeepsProjectHolders` | app | rule for domain content | – (stays in the planner) | – | – |
| `Rules\NoAgentIdentifier` | core | rule for accounts or icons | `core` package | `Models\User` | K6 |
| `Rules\NoBillingForAgents` | app | billing (optional module) | billing module (later) | – | – |
| `Rules\PostalCode` | app | billing (optional module) | billing module (later) | – | – |
| `Rules\RichTextRule` | app | rule for domain content | – (stays in the planner) | – | – |
| `Rules\SwissIban` | app | billing (optional module) | billing module (later) | – | – |
| `Services\AccountChange` | core | the lock for changes that can cost the last active admin (Auftrag 173) | `core` package | `Models\User` | K6 |
| `Services\AgentAccess` | core | accounts, agents, roles | `core` package | `Models\User` | K6 |
| `Services\AiContexts` | app | domain service | – (stays in the planner) | – | – |
| `Services\Billing\InvoicePdf` | app | billing (optional module) | billing module (later) | – | – |
| `Services\Billing\InvoicePdfRenderer` | app | billing (optional module) | billing module (later) | – | – |
| `Services\Billing\InvoiceService` | app | billing (optional module) | billing module (later) | – | – |
| `Services\Billing\InvoiceSheet` | app | billing (optional module) | billing module (later) | – | – |
| `Services\Billing\PaymentPartPage` | app | billing (optional module) | billing module (later) | – | – |
| `Services\Deletion` | mixed | trash: flow is core, almost everything else app. Split: trash in core with registered kinds | split | `Models\Comment`, `Models\Document`, `Models\Idea`, `Models\Milestone`, `Models\Project`, `Models\Task`, `Models\Todo`, `Models\User`, `Planer\PlanerLimits`, `Planer\PlanerRevision`, `Support\ProjectHolders` | K6 |
| `Services\DocumentAccessService` | app | domain service | – (stays in the planner) | – | – |
| `Services\DocumentPdf` | app | domain service | – (stays in the planner) | – | – |
| `Services\DocumentService` | app | domain service | – (stays in the planner) | – | – |
| `Services\IdeaChangeLog` | app | domain service | – (stays in the planner) | – | – |
| `Services\IdeaProposals` | app | domain service | – (stays in the planner) | – | – |
| `Services\ItemStatusSync` | app | domain service | – (stays in the planner) | – | – |
| `Services\KanbanOrdering` | app | domain service | – (stays in the planner) | – | – |
| `Services\LabelInputs` | app | domain service | – (stays in the planner) | – | – |
| `Services\MilestoneVersionOrder` | app | domain service | – (stays in the planner) | – | – |
| `Services\Ordering` | app | domain service | – (stays in the planner) | – | – |
| `Services\PlanTaskUpdates` | app | domain service | – (stays in the planner) | – | – |
| `Services\PlanTaskUpdatesRefused` | app | domain service | – (stays in the planner) | – | – |
| `Services\ProjectLabels` | app | domain service | – (stays in the planner) | – | – |
| `Services\PlannerAccountHoldings` | app | what the planner holds for an account (Auftrag 126, K3b) | – (stays in the planner) | – | – |
| `Services\ProjectAgentAreas` | app | the areas of agents are projects (implements `Core\Agents\AgentAreas`) | – (stays in the planner) | – | – |
| `Services\ProjectAreaDirectory` | app | the areas are projects (implements `Core\Rights\AreaDirectory`) | – (stays in the planner) | – | – |
| `Services\ProjectMembership` | app | domain service | – (stays in the planner) | – | – |
| `Services\ProjectStatistics` | app | domain service | – (stays in the planner) | – | – |
| `Services\ReleaseRules` | app | domain service | – (stays in the planner) | – | – |
| `Services\RoleAdministration` | core | accounts, agents, roles | `core` package | `Enums\Right`, `Models\User`, `Support\ProjectHolders` | K6 |
| `Services\SiblingOrder` | app | domain service | – (stays in the planner) | – | – |
| `Services\TaskLabels` | app | domain service | – (stays in the planner) | – | – |
| `Services\TaskNotifier` | app | domain service | – (stays in the planner) | – | – |
| `Services\TrashListing` | mixed | trash: flow is core, almost everything else app. Split: trash in core with registered kinds | split | `Enums\DocumentAccess`, `Models\Comment`, `Models\Document`, `Models\Idea`, `Models\Milestone`, `Models\Project`, `Models\Task`, `Models\Todo`, `Models\User`, `Support\RichTextDocument` | K6 |
| `Services\UserAvatar` | core | accounts, agents, roles | `core` package | `Models\User` | K6 |
| `Services\UserDeletion` | core | deletes an account; the app takes part through `Core\Accounts\AccountHoldings` (Auftrag 126, K3b) | `core` package | `Models\User` | K6 |
| `Services\UserDeactivation` | core | deactivates and reactivates a person (Auftrag 111) | `core` package | `Models\User` | K6 |
| `Services\UserInvitation` | core | accounts, agents, roles | `core` package | `Models\User` | K6 |
| `Services\UserSecurity` | identity | security state of an account | `identity` module | `Models\User` | K6 |
| `Support\AccountReadiness` | identity | sign-in, password, strong authentication | `identity` module | – | K6 |
| `Support\AppSettings` | core | settings, build, environment, MCP, search | `core` package | `Models\User` | K6 |
| `Support\Billing\CreditorReference` | app | billing (optional module) | billing module (later) | – | – |
| `Support\Billing\Iban` | app | billing (optional module) | billing module (later) | – | – |
| `Support\Billing\InvoiceNumber` | app | billing (optional module) | billing module (later) | – | – |
| `Support\BuildInfo` | core | settings, build, environment, MCP, search | `core` package | – | K6 |
| `Support\ClosestName` | core | settings, build, environment, MCP, search | `core` package | – | K6 |
| `Support\CommitValue` | app | domain helper (commit, document, RichText) | – (stays in the planner) | – | – |
| `Support\DeploymentEnvironment` | core | settings, build, environment, MCP, search | `core` package | – | K6 |
| `Support\DocumentContent` | app | domain helper (commit, document, RichText) | – (stays in the planner) | – | – |
| `Support\DocumentSearch` | app | domain helper (commit, document, RichText) | – (stays in the planner) | – | – |
| `Support\InvalidDocumentContent` | app | domain helper (commit, document, RichText) | – (stays in the planner) | – | – |
| `Support\McpScopes` | core | settings, build, environment, MCP, search | `core` package | – | K6 |
| `Support\McpTokens` | core | settings, build, environment, MCP, search | `core` package | `Models\User` | K6 |
| `Support\PasswordPolicy` | identity | sign-in, password, strong authentication | `identity` module | – | K6 |
| `Support\PermissionMatrix` | core | table role × right for the system and an area, from the catalog | `core` package | – | K6 |
| `Support\PlannerRights` | app | registers the rights of the planner with the base | – (stays in the planner) | – | – |
| `Support\ProjectHolders` | app | who keeps a project alive (last holder) | – (stays in the planner) | – | – |
| `Support\RichTextDocument` | app | domain helper (commit, document, RichText) | – (stays in the planner) | – | – |
| `Support\Rights` | core | rights check, knows an area only through `Core\Rights\RightsScope` and the rights of the app only through `Core\Rights\RightsCatalog` | `core` package | `Models\User` | K6 |
| `Support\RightsDefaults` | core | writes the standard rights of the configuration into the tables, knows no right by name | `core` package | – | K6 |
| `Support\StrongAuthentication` | identity | sign-in, password, strong authentication | `identity` module | `Models\User` | K6 |
| `Support\TaskAssignment` | app | who may assign a task to whom | – (stays in the planner) | – | – |
| `Support\TextSearch` | core | settings, build, environment, MCP, search | `core` package | – | K6 |
| `Tools\AddComment` | app | tool for plans, tasks, ideas | – (stays in the planner) | – | – |
| `Tools\CreateAgentToken` | core | tool for accounts and agents | `core` package | `Core\Agents\AgentLaunchConfig`, `Models\User` | K6 |
| `Tools\CreateIdea` | app | tool for plans, tasks, ideas | – (stays in the planner) | – | – |
| `Tools\ExportPlan` | app | tool for plans, tasks, ideas | – (stays in the planner) | – | – |
| `Tools\GetAgentLaunchConfig` | core | tool for accounts and agents | `core` package | `Core\Agents\AgentLaunchConfig`, `Models\User` | K6 |
| `Tools\GetIdea` | app | tool for plans, tasks, ideas | – (stays in the planner) | – | – |
| `Tools\GetProjectAiContext` | app | tool for plans, tasks, ideas | – (stays in the planner) | – | – |
| `Tools\GetProjectStatistics` | app | tool for plans, tasks, ideas | – (stays in the planner) | – | – |
| `Tools\ImportPlan` | app | tool for plans, tasks, ideas | – (stays in the planner) | – | – |
| `Tools\ListComments` | app | tool for plans, tasks, ideas | – (stays in the planner) | – | – |
| `Tools\ListIdeas` | app | tool for plans, tasks, ideas | – (stays in the planner) | – | – |
| `Tools\ListProjects` | app | tool for plans, tasks, ideas | – (stays in the planner) | – | – |
| `Tools\ListTasks` | app | tool for plans, tasks, ideas | – (stays in the planner) | – | – |
| `Tools\ListTemplates` | app | tool for plans, tasks, ideas | – (stays in the planner) | – | – |
| `Tools\ListUsers` | core | tool for accounts and agents | `core` package | `Models\Project`, `Models\User` | K6 |
| `Tools\Reorder` | app | tool for plans, tasks, ideas | – (stays in the planner) | – | – |
| `Tools\RevokeAgentToken` | core | tool for accounts and agents | `core` package | `Models\User` | K6 |
| `Tools\Schema` | mixed | schema information for tools. Split: split together with the schema (K5) | split | – | K5 |
| `Tools\Support\ConfirmsAgentAccess` | core | tool layer for MCP and the assistant | `core` package | `Core\Agents\AgentDirectory`, `Core\Agents\AgentLaunchConfig`, `Models\User` | K6 |
| `Tools\Support\GraphQLFailed` | core | tool layer for MCP and the assistant | `core` package | – | K6 |
| `Tools\Support\GraphQLRunner` | core | tool layer for MCP and the assistant | `core` package | `Models\User` | K6 |
| `Tools\Support\LikeSearch` | core | tool layer for MCP and the assistant | `core` package | – | K6 |
| `Tools\Support\McpCursor` | core | tool layer for MCP and the assistant | `core` package | – | K6 |
| `Tools\Support\McpText` | core | tool layer for MCP and the assistant | `core` package | – | K6 |
| `Tools\Support\ToolArguments` | core | tool layer for MCP and the assistant | `core` package | – | K6 |
| `Tools\Tool` | core | tool layer for MCP and the assistant | `core` package | `Models\User` | K6 |
| `Tools\ToolRegistry` | mixed | list of all tools, core and app. Split: registration in the kit, the app registers its tools | split | – | K4 |
| `Tools\ToolResult` | core | tool layer for MCP and the assistant | `core` package | – | K6 |
| `Tools\UpdateIdea` | app | tool for plans, tasks, ideas | – (stays in the planner) | – | – |
| `Tools\UpdateTasks` | app | tool for plans, tasks, ideas | – (stays in the planner) | – | – |
| `Tools\WhoAmI` | core | tool for accounts and agents | `core` package | `Models\User` | K6 |
| `Webhooks\PlanerWebhooks` | app | webhooks of the plan | – (stays in the planner) | – | – |
| `Webhooks\UnreachableTarget` | app | webhooks of the plan | – (stays in the planner) | – | – |
| `Webhooks\WebhookFailed` | app | webhooks of the plan | – (stays in the planner) | – | – |
| `Webhooks\WebhookSender` | app | webhooks of the plan | – (stays in the planner) | – | – |
| `Webhooks\WebhookTarget` | app | webhooks of the plan | – (stays in the planner) | – | – |

### Backend: config

| Unit | Kind | Reason | Target in the kit | Coupling | Step |
|---|---|---|---|---|---|
| `config/agents.php` | core | agent templates and rules | `core` package | – | K6 |
| `config/api.php` | core | API limits | `core` package | – | K6 |
| `config/app.php` | core | App-Grundwerte | `core` package | – | K6 |
| `config/auth.php` | identity | guards, passwords, OAuth | `identity` module | – | K6 |
| `config/boost.php` | core | development (Laravel Boost) | `core` package | – | – |
| `config/build.php` | core | build information | `core` package | – | K6 |
| `config/cache.php` | core | Laravel | `core` package | – | – |
| `config/cors.php` | core | Laravel | `core` package | – | – |
| `config/database.php` | core | Laravel | `core` package | – | – |
| `config/filesystems.php` | core | Laravel | `core` package | – | – |
| `config/fortify.php` | identity | Fortify | `identity` module | – | K6 |
| `config/lighthouse.php` | core | GraphQL server (namespaces, middleware) | `core` package | – | K5 |
| `config/local_accounts.php` | core | local accounts | `core` package | – | K6 |
| `config/logging.php` | core | Laravel | `core` package | – | – |
| `config/mail.php` | core | Laravel | `core` package | – | – |
| `config/mcp.php` | mixed | MCP defaults and the tools of the planner. Split: defaults in the kit, tool list of the app | split | – | K4 |
| `config/permissions.php` | app | standard functions and roles of the planner; places the functions of the base (`Core\Rights\CoreRightsDefaults`) | – (stays in the planner) | – | – |
| `config/queue.php` | core | Laravel | `core` package | – | – |
| `config/sanctum.php` | core | SPA sign-in | `core` package | – | K6 |
| `config/services.php` | mixed | services: mail, Claude API. Split: mail in the kit, Claude API with the assistant | split | – | K6 |
| `config/session.php` | core | Laravel | `core` package | – | – |

### Backend: language files

| Unit | Kind | Reason | Target in the kit | Coupling | Step |
|---|---|---|---|---|---|
| `lang/*/agents.php` (de, en) | core | agents | `core` package | – | K6 |
| `lang/*/ai_context.php` (de, en) | app | AI context of the project | – (stays in the planner) | – | – |
| `lang/*/assistant.php` (de, en) | app | assistant | – (stays in the planner) | – | – |
| `lang/*/auth.php` (de only) | identity | sign-in | `identity` module | – | K6 |
| `lang/*/billing.php` (de, en) | app | billing (optional module) | – (stays in the planner) | – | – |
| `lang/*/console.php` (de, en) | mixed | texts of all commands, core and app. Split: each command into the file of its part | split | – | K6 |
| `lang/*/core_rights.php` (de, en) | core | texts of the rights of the base | `core` package | – | K6 |
| `lang/*/documents.php` (de, en) | app | documents | – (stays in the planner) | – | – |
| `lang/*/graphql.php` (de, en) | mixed | error texts of the API, core and app. Split: split with the schema | split | – | K5 |
| `lang/*/icon.php` (de, en) | core | icon picker | `core` package | – | K6 |
| `lang/*/ideas.php` (de, en) | app | ideas | – (stays in the planner) | – | – |
| `lang/*/labels.php` (de, en) | app | labels | – (stays in the planner) | – | – |
| `lang/*/mail.php` (de, en) | mixed | mails about accounts and tasks. Split: account mails in the kit, task mails in the app | split | – | K6 |
| `lang/*/oauth.php` (de, en) | identity | sign-in service | `identity` module | – | K6 |
| `lang/*/ordering.php` (de, en) | app | order in the plan | – (stays in the planner) | – | – |
| `lang/*/passwords.php` (de, en) | identity | password reset | `identity` module | – | K6 |
| `lang/*/pdf.php` (de, en) | core | PDF frame | `core` package | – | K6 |
| `lang/*/planer.php` (de, en) | app | planner format | – (stays in the planner) | – | – |
| `lang/*/projects.php` (de, en) | app | projects | – (stays in the planner) | – | – |
| `lang/*/release.php` (de, en) | app | release | – (stays in the planner) | – | – |
| `lang/*/richtext.php` (de, en) | app | RichText | – (stays in the planner) | – | – |
| `lang/*/rights.php` (de, en) | app | texts of the rights of the planner | – (stays in the planner) | – | – |
| `lang/*/roles.php` (de, en) | core | roles | `core` package | – | K6 |
| `lang/*/trash.php` (de, en) | mixed | trash. Split: split with the trash | split | – | K6 |
| `lang/*/validation.php` (de, en) | core | Laravel validation | `core` package | – | K6 |
| `lang/*/verification.php` (de, en) | identity | email verification | `identity` module | – | K6 |

### GraphQL: types

| Unit | Kind | Reason | Target in the kit | Coupling | Step |
|---|---|---|---|---|---|
| `enum AgentAccessState` (agents.graphql) | core | core type | `core` package | – | K5 |
| `type Agent` (agents.graphql) | core | core type | `core` package | – | K5 |
| `type AgentTemplate` (agents.graphql) | core | core type | `core` package | – | K5 |
| `type AgentSharedRules` (agents.graphql) | core | core type | `core` package | – | K5 |
| `type AgentProjectResult` (agents.graphql) | mixed | assign an agent to a project. Split: area instead of project | split | – | K5 |
| `type SetAgentProjectsResult` (agents.graphql) | mixed | assign an agent to projects. Split: area instead of project | split | – | K5 |
| `type AgentLaunchProject` (agents.graphql) | mixed | project in the launch configuration. Split: area instead of project | split | – | K5 |
| `type AgentLaunchEntry` (agents.graphql) | core | core type | `core` package | – | K5 |
| `type AgentLaunchConfig` (agents.graphql) | mixed | launch configuration of an agent with projects. Split: projects through the area contract | split | – | K5 |
| `inputtype CreateAgentInput` (agents.graphql) | core | core type | `core` package | – | K5 |
| `inputtype UpdateAgentProfileInput` (agents.graphql) | core | core type | `core` package | – | K5 |
| `inputtype AgentTemplateInput` (agents.graphql) | core | core type | `core` package | – | K5 |
| `inputtype AgentSharedRulesInput` (agents.graphql) | core | core type | `core` package | – | K5 |
| `extend type User` (agents.graphql) | core | extension in agents.graphql: account with fields about projects, tasks, ideas | `core` package | – | K5 |
| `type Customer` (billing.graphql) | app | billing (optional module) | billing module (later) | – | – |
| `type BillingSettings` (billing.graphql) | app | billing (optional module) | billing module (later) | – | – |
| `inputtype CustomerInput` (billing.graphql) | app | billing (optional module) | billing module (later) | – | – |
| `inputtype BillingSettingsInput` (billing.graphql) | app | billing (optional module) | billing module (later) | – | – |
| `enum InvoiceStatus` (billing.graphql) | app | billing (optional module) | billing module (later) | – | – |
| `type InvoiceAddress` (billing.graphql) | app | billing (optional module) | billing module (later) | – | – |
| `type InvoiceSender` (billing.graphql) | app | billing (optional module) | billing module (later) | – | – |
| `type InvoiceItem` (billing.graphql) | app | billing (optional module) | billing module (later) | – | – |
| `type Invoice` (billing.graphql) | app | billing (optional module) | billing module (later) | – | – |
| `type InvoiceTotals` (billing.graphql) | app | billing (optional module) | billing module (later) | – | – |
| `type BillableMilestone` (billing.graphql) | app | billing (optional module) | billing module (later) | – | – |
| `type BillableProject` (billing.graphql) | app | billing (optional module) | billing module (later) | – | – |
| `type BillableGroup` (billing.graphql) | app | billing (optional module) | billing module (later) | – | – |
| `type BillingHint` (billing.graphql) | app | billing (optional module) | billing module (later) | – | – |
| `type BillingOverview` (billing.graphql) | app | billing (optional module) | billing module (later) | – | – |
| `inputtype InvoiceItemInput` (billing.graphql) | app | billing (optional module) | billing module (later) | – | – |
| `type PdfLayout` (billing.graphql) | core | core type | `core` package | – | K5 |
| `type Letterhead` (billing.graphql) | core | core type | `core` package | – | K5 |
| `type PdfFont` (billing.graphql) | core | core type | `core` package | – | K5 |
| `type PdfFrame` (billing.graphql) | core | core type | `core` package | – | K5 |
| `inputtype PdfLayoutInput` (billing.graphql) | core | core type | `core` package | – | K5 |
| `inputtype PdfFrameInput` (billing.graphql) | core | core type | `core` package | – | K5 |
| `extend type Project` (billing.graphql) | app | extension in billing.graphql: billing (optional module) | – (stays in the planner) | – | – |
| `extend type Milestone` (billing.graphql) | app | extension in billing.graphql: billing (optional module) | – (stays in the planner) | – | – |
| `enum Locale` (enums.graphql) | core | core type | `core` package | – | K5 |
| `enum ItemStatus` (enums.graphql) | app | domain type | – (stays in the planner) | – | – |
| `enum Right` (enums.graphql) | mixed | all rights in one enum. Split: core rights in the kit, the app registers its rights | split | – | K5 |
| `enum RoleScope` (enums.graphql) | core | core type | `core` package | – | K5 |
| `enum UserActivity` (enums.graphql) | core | core type | `core` package | – | K5 |
| `enum LabelColor` (enums.graphql) | app | domain type | – (stays in the planner) | – | – |
| `enum ReleaseStatus` (enums.graphql) | app | domain type | – (stays in the planner) | – | – |
| `enum TrashItemType` (enums.graphql) | mixed | kinds in the trash. Split: registered kinds | split | – | K6 |
| `enum TaskStatus` (enums.graphql) | app | domain type | – (stays in the planner) | – | – |
| `enum TemplateLabelMode` (enums.graphql) | app | domain type | – (stays in the planner) | – | – |
| `enum ImportMode` (enums.graphql) | app | domain type | – (stays in the planner) | – | – |
| `enum ImportChangeKind` (enums.graphql) | app | domain type | – (stays in the planner) | – | – |
| `enum WebhookKind` (enums.graphql) | app | domain type | – (stays in the planner) | – | – |
| `enum IdeaStatus` (enums.graphql) | app | domain type | – (stays in the planner) | – | – |
| `enum IdeaKind` (enums.graphql) | app | domain type | – (stays in the planner) | – | – |
| `enum DocumentAccess` (enums.graphql) | app | domain type | – (stays in the planner) | – | – |
| `enum DocumentShareAccess` (enums.graphql) | app | domain type | – (stays in the planner) | – | – |
| `enum DocumentKind` (enums.graphql) | app | domain type | – (stays in the planner) | – | – |
| `type OAuthClient` (identity.graphql) | identity | sign-in service, passkeys | `identity` module | – | K5 |
| `type NewOAuthClient` (identity.graphql) | identity | sign-in service, passkeys | `identity` module | – | K5 |
| `inputtype CreateUserInput` (inputs.graphql) | core | core type | `core` package | – | K5 |
| `inputtype UpdateUserInput` (inputs.graphql) | core | core type | `core` package | – | K5 |
| `inputtype CreateProjectInput` (inputs.graphql) | app | domain type | – (stays in the planner) | – | – |
| `inputtype ProjectMemberInput` (inputs.graphql) | app | domain type | – (stays in the planner) | – | – |
| `inputtype UpdateProjectInput` (inputs.graphql) | app | domain type | – (stays in the planner) | – | – |
| `inputtype CreateMilestoneInput` (inputs.graphql) | app | domain type | – (stays in the planner) | – | – |
| `inputtype UpdateMilestoneInput` (inputs.graphql) | app | domain type | – (stays in the planner) | – | – |
| `inputtype CreateTodoInput` (inputs.graphql) | app | domain type | – (stays in the planner) | – | – |
| `inputtype UpdateTodoInput` (inputs.graphql) | app | domain type | – (stays in the planner) | – | – |
| `inputtype LabelNameInput` (inputs.graphql) | app | domain type | – (stays in the planner) | – | – |
| `inputtype LabelInput` (inputs.graphql) | app | domain type | – (stays in the planner) | – | – |
| `inputtype TemplateInput` (inputs.graphql) | app | domain type | – (stays in the planner) | – | – |
| `inputtype UpdateTemplateInput` (inputs.graphql) | app | domain type | – (stays in the planner) | – | – |
| `inputtype UserStoryInput` (inputs.graphql) | app | domain type | – (stays in the planner) | – | – |
| `inputtype CreateTaskInput` (inputs.graphql) | app | domain type | – (stays in the planner) | – | – |
| `inputtype UpdateTaskInput` (inputs.graphql) | app | domain type | – (stays in the planner) | – | – |
| `inputtype AddCommentInput` (inputs.graphql) | app | domain type | – (stays in the planner) | – | – |
| `inputtype UpdateCommentInput` (inputs.graphql) | app | domain type | – (stays in the planner) | – | – |
| `inputtype LocalizedNameInput` (inputs.graphql) | core | core type | `core` package | – | K5 |
| `inputtype CreateRoleInput` (inputs.graphql) | core | core type | `core` package | – | K5 |
| `inputtype UpdateRoleInput` (inputs.graphql) | core | core type | `core` package | – | K5 |
| `inputtype CreateRoleFunctionInput` (inputs.graphql) | core | core type | `core` package | – | K5 |
| `inputtype UpdateRoleFunctionInput` (inputs.graphql) | core | core type | `core` package | – | K5 |
| `inputtype ProjectWebhookInput` (inputs.graphql) | app | domain type | – (stays in the planner) | – | – |
| `inputtype CreateIdeaInput` (inputs.graphql) | app | domain type | – (stays in the planner) | – | – |
| `inputtype UpdateIdeaInput` (inputs.graphql) | app | domain type | – (stays in the planner) | – | – |
| `inputtype ProjectAiContextInput` (inputs.graphql) | app | domain type | – (stays in the planner) | – | – |
| `inputtype CreateDocumentInput` (inputs.graphql) | app | domain type | – (stays in the planner) | – | – |
| `inputtype UpdateDocumentInput` (inputs.graphql) | app | domain type | – (stays in the planner) | – | – |
| `inputtype DocumentSharingInput` (inputs.graphql) | app | domain type | – (stays in the planner) | – | – |
| `inputtype DocumentShareInput` (inputs.graphql) | app | domain type | – (stays in the planner) | – | – |
| `enum PlanChoiceKind` (plan.graphql) | app | domain type | – (stays in the planner) | – | – |
| `type PlanChoice` (plan.graphql) | app | domain type | – (stays in the planner) | – | – |
| `type PlanDraft` (plan.graphql) | app | domain type | – (stays in the planner) | – | – |
| `enum PlanChatRole` (plan.graphql) | app | domain type | – (stays in the planner) | – | – |
| `inputtype PlanChatMessageInput` (plan.graphql) | app | domain type | – (stays in the planner) | – | – |
| `enum PlanTargetKind` (plan.graphql) | app | domain type | – (stays in the planner) | – | – |
| `scalar Date` (scalars.graphql) | core | core type | `core` package | – | K5 |
| `scalar DateTime` (scalars.graphql) | core | core type | `core` package | – | K5 |
| `scalar RichText` (scalars.graphql) | app | domain type | – (stays in the planner) | – | – |
| `scalar Upload` (scalars.graphql) | core | core type | `core` package | – | K5 |
| `type User` (types.graphql) | mixed | account with fields about projects, tasks, ideas. Split: core fields in the kit, app fields as `extend type User` of the app | split | – | K5 |
| `type Passkey` (types.graphql) | identity | sign-in service, passkeys | `identity` module | – | K5 |
| `type ApiToken` (types.graphql) | core | core type | `core` package | – | K5 |
| `type NewApiToken` (types.graphql) | core | core type | `core` package | – | K5 |
| `type Project` (types.graphql) | app | domain type | – (stays in the planner) | – | – |
| `type ProjectMember` (types.graphql) | app | domain type | – (stays in the planner) | – | – |
| `type MemberCandidate` (types.graphql) | app | domain type | – (stays in the planner) | – | – |
| `type Release` (types.graphql) | app | domain type | – (stays in the planner) | – | – |
| `type Milestone` (types.graphql) | app | domain type | – (stays in the planner) | – | – |
| `type Todo` (types.graphql) | app | domain type | – (stays in the planner) | – | – |
| `type UserStory` (types.graphql) | app | domain type | – (stays in the planner) | – | – |
| `type Task` (types.graphql) | app | domain type | – (stays in the planner) | – | – |
| `type LabelName` (types.graphql) | app | domain type | – (stays in the planner) | – | – |
| `type Label` (types.graphql) | app | domain type | – (stays in the planner) | – | – |
| `type Template` (types.graphql) | app | domain type | – (stays in the planner) | – | – |
| `type TemplateLabel` (types.graphql) | app | domain type | – (stays in the planner) | – | – |
| `type TemplateOutlineMilestone` (types.graphql) | app | domain type | – (stays in the planner) | – | – |
| `type TemplateOutlineTodo` (types.graphql) | app | domain type | – (stays in the planner) | – | – |
| `type TemplateOutlineTask` (types.graphql) | app | domain type | – (stays in the planner) | – | – |
| `type Comment` (types.graphql) | app | domain type | – (stays in the planner) | – | – |
| `type AppSettings` (types.graphql) | core | core type | `core` package | – | K5 |
| `type ProjectCounts` (types.graphql) | app | domain type | – (stays in the planner) | – | – |
| `type ProjectStatistics` (types.graphql) | app | domain type | – (stays in the planner) | – | – |
| `type WeekCount` (types.graphql) | app | domain type | – (stays in the planner) | – | – |
| `type MilestoneCounts` (types.graphql) | app | domain type | – (stays in the planner) | – | – |
| `type TaskStatusCount` (types.graphql) | app | domain type | – (stays in the planner) | – | – |
| `type TaskLabelCount` (types.graphql) | app | domain type | – (stays in the planner) | – | – |
| `type TaskPersonCount` (types.graphql) | app | domain type | – (stays in the planner) | – | – |
| `type TaskDueCounts` (types.graphql) | app | domain type | – (stays in the planner) | – | – |
| `type MilestoneStatistics` (types.graphql) | app | domain type | – (stays in the planner) | – | – |
| `type Progress` (types.graphql) | app | domain type | – (stays in the planner) | – | – |
| `type KanbanColumn` (types.graphql) | app | domain type | – (stays in the planner) | – | – |
| `type Dashboard` (types.graphql) | app | domain type | – (stays in the planner) | – | – |
| `type PermissionMatrix` (types.graphql) | mixed | rights table for system and project. Split: table in the kit, project rows through the contract | split | – | K5 |
| `type SystemRightRow` (types.graphql) | core | core type | `core` package | – | K5 |
| `type ProjectRightRow` (types.graphql) | mixed | rights row per project role. Split: row per area role | split | – | K5 |
| `type Role` (types.graphql) | core | core type | `core` package | – | K5 |
| `type RoleFunction` (types.graphql) | core | core type | `core` package | – | K5 |
| `type LocalizedName` (types.graphql) | core | core type | `core` package | – | K5 |
| `type TrashItem` (types.graphql) | mixed | entry in the trash. Split: registered kinds | split | – | K6 |
| `type TrashChildCount` (types.graphql) | mixed | trash. Split: registered kinds | split | – | K6 |
| `type ImportResult` (types.graphql) | app | domain type | – (stays in the planner) | – | – |
| `type ImportChange` (types.graphql) | app | domain type | – (stays in the planner) | – | – |
| `type ImportError` (types.graphql) | app | domain type | – (stays in the planner) | – | – |
| `type ImportWarning` (types.graphql) | app | domain type | – (stays in the planner) | – | – |
| `type ImportId` (types.graphql) | app | domain type | – (stays in the planner) | – | – |
| `type ProjectWebhook` (types.graphql) | app | domain type | – (stays in the planner) | – | – |
| `type WebhookTestResult` (types.graphql) | app | domain type | – (stays in the planner) | – | – |
| `type IdeaProjectCount` (types.graphql) | app | domain type | – (stays in the planner) | – | – |
| `type IdeaFilterOptions` (types.graphql) | app | domain type | – (stays in the planner) | – | – |
| `type Idea` (types.graphql) | app | domain type | – (stays in the planner) | – | – |
| `type ProjectAiContext` (types.graphql) | app | domain type | – (stays in the planner) | – | – |
| `type Document` (types.graphql) | app | domain type | – (stays in the planner) | – | – |
| `type DocumentVersion` (types.graphql) | app | domain type | – (stays in the planner) | – | – |
| `type DocumentShare` (types.graphql) | app | domain type | – (stays in the planner) | – | – |
| `type DocumentFile` (types.graphql) | app | domain type | – (stays in the planner) | – | – |
| `enum OrderLevel` (types.graphql) | app | domain type | – (stays in the planner) | – | – |
| `type OrderResult` (types.graphql) | app | domain type | – (stays in the planner) | – | – |
| `type MilestoneVersionOrderPlan` (types.graphql) | app | domain type | – (stays in the planner) | – | – |
| `type OrderMilestone` (types.graphql) | app | domain type | – (stays in the planner) | – | – |
| `type OrderPlanRow` (types.graphql) | app | domain type | – (stays in the planner) | – | – |

### GraphQL: Query and Mutation

| Unit | Kind | Reason | Target in the kit | Coupling | Step |
|---|---|---|---|---|---|
| `Query.agents` (agents.graphql) | core | Resolver `Core\Agents\GraphQL\AgentQueries` | `core` package | – | K5 |
| `Query.agent` (agents.graphql) | core | Resolver `Core\Agents\GraphQL\AgentQueries` | `core` package | – | K5 |
| `Query.agentTemplates` (agents.graphql) | core | Resolver `Core\Agents\GraphQL\AgentQueries` | `core` package | – | K5 |
| `Query.agentTemplate` (agents.graphql) | core | Resolver `Core\Agents\GraphQL\AgentQueries` | `core` package | – | K5 |
| `Query.agentSharedRules` (agents.graphql) | core | Resolver `Core\Agents\GraphQL\AgentQueries` | `core` package | – | K5 |
| `Query.agentModels` (agents.graphql) | core | Resolver `Core\Agents\GraphQL\AgentQueries` | `core` package | – | K5 |
| `Query.agentLaunchConfig` (agents.graphql) | core | Resolver `Core\Agents\GraphQL\AgentQueries` | `core` package | – | K5 |
| `Mutation.createAgent` (agents.graphql) | core | Resolver `Core\Agents\GraphQL\AgentMutations` | `core` package | – | K5 |
| `Mutation.updateAgentProfile` (agents.graphql) | core | Resolver `Core\Agents\GraphQL\AgentMutations` | `core` package | – | K5 |
| `Mutation.setAgentProjects` (agents.graphql) | core | Resolver `Core\Agents\GraphQL\AgentMutations` | `core` package | – | K5 |
| `Mutation.deactivateAgent` (agents.graphql) | core | Resolver `Core\Agents\GraphQL\AgentMutations` | `core` package | – | K5 |
| `Mutation.reactivateAgent` (agents.graphql) | core | Resolver `Core\Agents\GraphQL\AgentMutations` | `core` package | – | K5 |
| `Mutation.upsertAgentTemplate` (agents.graphql) | core | Resolver `Core\Agents\GraphQL\AgentMutations` | `core` package | – | K5 |
| `Mutation.deleteAgentTemplate` (agents.graphql) | core | Resolver `Core\Agents\GraphQL\AgentMutations` | `core` package | – | K5 |
| `Mutation.resetAgentTemplate` (agents.graphql) | core | Resolver `Core\Agents\GraphQL\AgentMutations` | `core` package | – | K5 |
| `Mutation.updateAgentSharedRules` (agents.graphql) | core | Resolver `Core\Agents\GraphQL\AgentMutations` | `core` package | – | K5 |
| `Query.customers` (billing.graphql) | app | Resolver `GraphQL\Billing\CustomerQueries` | – (stays in the planner) | – | – |
| `Query.customer` (billing.graphql) | app | returns `Customer` | – (stays in the planner) | – | – |
| `Query.billingSettings` (billing.graphql) | app | Resolver `GraphQL\Billing\BillingSettingsMutations` | – (stays in the planner) | – | – |
| `Query.billingOverview` (billing.graphql) | app | Resolver `GraphQL\Billing\InvoiceQueries` | – (stays in the planner) | – | – |
| `Query.invoices` (billing.graphql) | app | Resolver `GraphQL\Billing\InvoiceQueries` | – (stays in the planner) | – | – |
| `Query.invoice` (billing.graphql) | app | returns `Invoice` | – (stays in the planner) | – | – |
| `Query.pdfFrame` (billing.graphql) | app | Resolver `GraphQL\Billing\PdfFrameMutations` | – (stays in the planner) | – | – |
| `Query.letterheadAvailable` (billing.graphql) | app | Resolver `GraphQL\Billing\PdfFrameMutations` | – (stays in the planner) | – | – |
| `Query.invoiceTotals` (billing.graphql) | app | Resolver `GraphQL\Billing\InvoiceQueries` | – (stays in the planner) | – | – |
| `Mutation.createCustomer` (billing.graphql) | app | Resolver `GraphQL\Billing\CustomerMutations` | – (stays in the planner) | – | – |
| `Mutation.updateCustomer` (billing.graphql) | app | Resolver `GraphQL\Billing\CustomerMutations` | – (stays in the planner) | – | – |
| `Mutation.archiveCustomer` (billing.graphql) | app | Resolver `GraphQL\Billing\CustomerMutations` | – (stays in the planner) | – | – |
| `Mutation.setProjectCustomer` (billing.graphql) | app | Resolver `GraphQL\Billing\CustomerMutations` | – (stays in the planner) | – | – |
| `Mutation.setProjectShowPrices` (billing.graphql) | app | Resolver `GraphQL\Billing\CustomerMutations` | – (stays in the planner) | – | – |
| `Mutation.setMilestonePrice` (billing.graphql) | app | Resolver `GraphQL\Billing\CustomerMutations` | – (stays in the planner) | – | – |
| `Mutation.updateBillingSettings` (billing.graphql) | app | Resolver `GraphQL\Billing\BillingSettingsMutations` | – (stays in the planner) | – | – |
| `Mutation.createInvoiceDraft` (billing.graphql) | app | Resolver `GraphQL\Billing\InvoiceMutations` | – (stays in the planner) | – | – |
| `Mutation.updateInvoiceDraft` (billing.graphql) | app | Resolver `GraphQL\Billing\InvoiceMutations` | – (stays in the planner) | – | – |
| `Mutation.deleteInvoiceDraft` (billing.graphql) | app | Resolver `GraphQL\Billing\InvoiceMutations` | – (stays in the planner) | – | – |
| `Mutation.issueInvoice` (billing.graphql) | app | Resolver `GraphQL\Billing\InvoiceMutations` | – (stays in the planner) | – | – |
| `Mutation.markInvoicePaid` (billing.graphql) | app | Resolver `GraphQL\Billing\InvoiceMutations` | – (stays in the planner) | – | – |
| `Mutation.cancelInvoice` (billing.graphql) | app | Resolver `GraphQL\Billing\InvoiceMutations` | – (stays in the planner) | – | – |
| `Mutation.exportInvoicePdf` (billing.graphql) | app | Resolver `GraphQL\Billing\InvoiceMutations` | – (stays in the planner) | – | – |
| `Mutation.previewInvoicePdf` (billing.graphql) | app | Resolver `GraphQL\Billing\InvoiceMutations` | – (stays in the planner) | – | – |
| `Mutation.uploadLetterhead` (billing.graphql) | app | Resolver `GraphQL\Billing\PdfFrameMutations` | – (stays in the planner) | – | – |
| `Mutation.removeLetterhead` (billing.graphql) | app | Resolver `GraphQL\Billing\PdfFrameMutations` | – (stays in the planner) | – | – |
| `Mutation.updatePdfFrame` (billing.graphql) | app | Resolver `GraphQL\Billing\PdfFrameMutations` | – (stays in the planner) | – | – |
| `Mutation.sampleInvoicePdf` (billing.graphql) | app | Resolver `GraphQL\Billing\PdfFrameMutations` | – (stays in the planner) | – | – |
| `Query.oauthClients` (identity.graphql) | identity | Resolver `Core\Identity\GraphQL\OAuthClients` | `identity` module | – | K5 |
| `Mutation.createOAuthClient` (identity.graphql) | identity | Resolver `Core\Identity\GraphQL\CreateOAuthClient` | `identity` module | – | K5 |
| `Mutation.revokeOAuthClient` (identity.graphql) | identity | Resolver `Core\Identity\GraphQL\RevokeOAuthClient` | `identity` module | – | K5 |
| `Mutation.createUser` (mutations.graphql) | core | Resolver `GraphQL\Mutations\CreateUser` | `core` package | – | K6 |
| `Mutation.updateUser` (mutations.graphql) | mixed | returns `User`. Split: core fields in the kit, app fields as `extend type User` of the app | split | – | K5 |
| `Mutation.resetUserTwoFactor` (mutations.graphql) | identity | Resolver `GraphQL\Mutations\ResetUserTwoFactor` | `identity` module | – | K6 |
| `Mutation.approveUser` (mutations.graphql) | identity | Resolver `GraphQL\Mutations\ApproveUser` | `identity` module | – | K6 |
| `Mutation.deactivateUser`, `Mutation.reactivateUser` (mutations.graphql) | core | Resolver `GraphQL\Mutations\UserDeactivationMutations` | `core` package | – | K6 |
| `Mutation.rejectUser` (mutations.graphql) | identity | Resolver `GraphQL\Mutations\RejectUser` | `identity` module | – | K6 |
| `Mutation.deleteUser` (mutations.graphql) | mixed | returns `User`. Split: core fields in the kit, app fields as `extend type User` of the app | split | – | K5 |
| `Mutation.updateMyNotifications` (mutations.graphql) | core | Resolver `GraphQL\Mutations\UpdateMyNotifications` | `core` package | – | K6 |
| `Mutation.updateMyAvatar` (mutations.graphql) | core | Resolver `GraphQL\Mutations\UpdateMyAvatar` | `core` package | – | K6 |
| `Mutation.deleteUserAvatar` (mutations.graphql) | core | Resolver `GraphQL\Mutations\DeleteUserAvatar` | `core` package | – | K6 |
| `Mutation.createApiToken` (mutations.graphql) | core | Resolver `GraphQL\Mutations\CreateApiToken` | `core` package | – | K6 |
| `Mutation.deleteApiToken` (mutations.graphql) | core | Resolver `GraphQL\Mutations\DeleteApiToken` | `core` package | – | K6 |
| `Mutation.createAgentToken` (mutations.graphql) | core | Resolver `GraphQL\Mutations\CreateAgentToken` | `core` package | – | K6 |
| `Mutation.revokeAgentToken` (mutations.graphql) | core | Resolver `GraphQL\Mutations\RevokeAgentToken` | `core` package | – | K6 |
| `Mutation.updateAppSettings` (mutations.graphql) | core | Resolver `GraphQL\Mutations\UpdateAppSettings` | `core` package | – | K6 |
| `Mutation.setProjectCreatorRole` (mutations.graphql) | core | Resolver `GraphQL\Mutations\SetProjectCreatorRole` | `core` package | – | K6 |
| `Mutation.createRole` (mutations.graphql) | core | Resolver `GraphQL\Mutations\ManageRoles` | `core` package | – | K6 |
| `Mutation.updateRole` (mutations.graphql) | core | Resolver `GraphQL\Mutations\ManageRoles` | `core` package | – | K6 |
| `Mutation.duplicateRole` (mutations.graphql) | core | Resolver `GraphQL\Mutations\ManageRoles` | `core` package | – | K6 |
| `Mutation.deleteRole` (mutations.graphql) | core | Resolver `GraphQL\Mutations\ManageRoles` | `core` package | – | K6 |
| `Mutation.setDefaultRole` (mutations.graphql) | core | Resolver `GraphQL\Mutations\ManageRoles` | `core` package | – | K6 |
| `Mutation.resetRole` (mutations.graphql) | core | Resolver `GraphQL\Mutations\ManageRoles` | `core` package | – | K6 |
| `Mutation.createRoleFunction` (mutations.graphql) | core | Resolver `GraphQL\Mutations\ManageRoleFunctions` | `core` package | – | K6 |
| `Mutation.updateRoleFunction` (mutations.graphql) | core | Resolver `GraphQL\Mutations\ManageRoleFunctions` | `core` package | – | K6 |
| `Mutation.duplicateRoleFunction` (mutations.graphql) | core | Resolver `GraphQL\Mutations\ManageRoleFunctions` | `core` package | – | K6 |
| `Mutation.deleteRoleFunction` (mutations.graphql) | core | Resolver `GraphQL\Mutations\ManageRoleFunctions` | `core` package | – | K6 |
| `Mutation.resetRoleFunction` (mutations.graphql) | core | Resolver `GraphQL\Mutations\ManageRoleFunctions` | `core` package | – | K6 |
| `Mutation.createTemplate` (mutations.graphql) | app | Resolver `GraphQL\Mutations\SaveTemplate` | – (stays in the planner) | – | – |
| `Mutation.createTemplateFromProject` (mutations.graphql) | app | Resolver `GraphQL\Mutations\TemplateFromPlan` | – (stays in the planner) | – | – |
| `Mutation.createTemplateFromFile` (mutations.graphql) | app | Resolver `GraphQL\Mutations\TemplateFromPlan` | – (stays in the planner) | – | – |
| `Mutation.duplicateTemplate` (mutations.graphql) | app | Resolver `GraphQL\Mutations\DuplicateTemplate` | – (stays in the planner) | – | – |
| `Mutation.updateTemplate` (mutations.graphql) | app | Resolver `GraphQL\Mutations\SaveTemplate` | – (stays in the planner) | – | – |
| `Mutation.deleteTemplate` (mutations.graphql) | app | Resolver `GraphQL\Mutations\DeleteTemplate` | – (stays in the planner) | – | – |
| `Mutation.updateProjectLabels` (mutations.graphql) | app | Resolver `GraphQL\Mutations\UpdateProjectLabels` | – (stays in the planner) | – | – |
| `Mutation.applyTemplateLabels` (mutations.graphql) | app | Resolver `GraphQL\Mutations\ApplyTemplateLabels` | – (stays in the planner) | – | – |
| `Mutation.setTaskLabels` (mutations.graphql) | app | Resolver `GraphQL\Mutations\SetTaskLabels` | – (stays in the planner) | – | – |
| `Mutation.createProject` (mutations.graphql) | app | Resolver `GraphQL\Mutations\CreateProject` | – (stays in the planner) | – | – |
| `Mutation.updateProject` (mutations.graphql) | app | returns `Project` | – (stays in the planner) | – | – |
| `Mutation.deleteProject` (mutations.graphql) | app | Resolver `GraphQL\Mutations\DeleteProject` | – (stays in the planner) | – | – |
| `Mutation.archiveProject` (mutations.graphql) | app | Resolver `GraphQL\Mutations\ArchiveProject` | – (stays in the planner) | – | – |
| `Mutation.unarchiveProject` (mutations.graphql) | app | Resolver `GraphQL\Mutations\ArchiveProject` | – (stays in the planner) | – | – |
| `Mutation.importPlan` (mutations.graphql) | app | Resolver `GraphQL\Mutations\ImportPlan` | – (stays in the planner) | – | – |
| `Mutation.draftPlan` (mutations.graphql) | app | Resolver `GraphQL\Mutations\DraftPlan` | – (stays in the planner) | – | – |
| `Mutation.setProjectWebhook` (mutations.graphql) | app | Resolver `GraphQL\Mutations\ProjectWebhookMutations` | – (stays in the planner) | – | – |
| `Mutation.removeProjectWebhook` (mutations.graphql) | app | Resolver `GraphQL\Mutations\ProjectWebhookMutations` | – (stays in the planner) | – | – |
| `Mutation.testProjectWebhook` (mutations.graphql) | app | Resolver `GraphQL\Mutations\ProjectWebhookMutations` | – (stays in the planner) | – | – |
| `Mutation.createIdea` (mutations.graphql) | app | Resolver `GraphQL\Mutations\IdeaMutations` | – (stays in the planner) | – | – |
| `Mutation.updateIdea` (mutations.graphql) | app | Resolver `GraphQL\Mutations\IdeaMutations` | – (stays in the planner) | – | – |
| `Mutation.setIdeaStatus` (mutations.graphql) | app | Resolver `GraphQL\Mutations\IdeaMutations` | – (stays in the planner) | – | – |
| `Mutation.adoptIdea` (mutations.graphql) | app | Resolver `GraphQL\Mutations\IdeaMutations` | – (stays in the planner) | – | – |
| `Mutation.discardIdea` (mutations.graphql) | app | Resolver `GraphQL\Mutations\IdeaMutations` | – (stays in the planner) | – | – |
| `Mutation.deleteIdea` (mutations.graphql) | app | Resolver `GraphQL\Mutations\IdeaMutations` | – (stays in the planner) | – | – |
| `Mutation.setProjectAiContext` (mutations.graphql) | app | Resolver `GraphQL\Mutations\AiContextMutations` | – (stays in the planner) | – | – |
| `Mutation.uploadProjectAiContextFile` (mutations.graphql) | app | Resolver `GraphQL\Mutations\AiContextMutations` | – (stays in the planner) | – | – |
| `Mutation.removeProjectAiContextFile` (mutations.graphql) | app | Resolver `GraphQL\Mutations\AiContextMutations` | – (stays in the planner) | – | – |
| `Mutation.clearProjectAiContext` (mutations.graphql) | app | Resolver `GraphQL\Mutations\AiContextMutations` | – (stays in the planner) | – | – |
| `Mutation.setProjectMember` (mutations.graphql) | app | Resolver `GraphQL\Mutations\SetProjectMember` | – (stays in the planner) | – | – |
| `Mutation.removeProjectMember` (mutations.graphql) | app | Resolver `GraphQL\Mutations\RemoveProjectMember` | – (stays in the planner) | – | – |
| `Mutation.createMilestone` (mutations.graphql) | app | returns `Milestone` | – (stays in the planner) | – | – |
| `Mutation.updateMilestone` (mutations.graphql) | app | returns `Milestone` | – (stays in the planner) | – | – |
| `Mutation.moveMilestone` (mutations.graphql) | app | Resolver `GraphQL\Mutations\MoveMilestone` | – (stays in the planner) | – | – |
| `Mutation.sortMilestones` (mutations.graphql) | app | Resolver `GraphQL\Mutations\SortMilestones` | – (stays in the planner) | – | – |
| `Mutation.reorderSiblings` (mutations.graphql) | app | Resolver `GraphQL\Mutations\ReorderSiblings` | – (stays in the planner) | – | – |
| `Mutation.deleteMilestone` (mutations.graphql) | app | Resolver `GraphQL\Mutations\DeleteMilestone` | – (stays in the planner) | – | – |
| `Mutation.createTodo` (mutations.graphql) | app | returns `Todo` | – (stays in the planner) | – | – |
| `Mutation.updateTodo` (mutations.graphql) | app | returns `Todo` | – (stays in the planner) | – | – |
| `Mutation.moveTodo` (mutations.graphql) | app | Resolver `GraphQL\Mutations\MoveTodo` | – (stays in the planner) | – | – |
| `Mutation.deleteTodo` (mutations.graphql) | app | Resolver `GraphQL\Mutations\DeleteTodo` | – (stays in the planner) | – | – |
| `Mutation.createTask` (mutations.graphql) | app | Resolver `GraphQL\Mutations\CreateTask` | – (stays in the planner) | – | – |
| `Mutation.updateTask` (mutations.graphql) | app | returns `Task` | – (stays in the planner) | – | – |
| `Mutation.addTaskCommit` (mutations.graphql) | app | Resolver `GraphQL\Mutations\TaskCommits` | – (stays in the planner) | – | – |
| `Mutation.removeTaskCommit` (mutations.graphql) | app | Resolver `GraphQL\Mutations\TaskCommits` | – (stays in the planner) | – | – |
| `Mutation.assignTask` (mutations.graphql) | app | Resolver `GraphQL\Mutations\AssignTask` | – (stays in the planner) | – | – |
| `Mutation.moveTask` (mutations.graphql) | app | Resolver `GraphQL\Mutations\MoveTask` | – (stays in the planner) | – | – |
| `Mutation.moveTaskInTodo` (mutations.graphql) | app | Resolver `GraphQL\Mutations\MoveTaskInTodo` | – (stays in the planner) | – | – |
| `Mutation.moveTaskToTodo` (mutations.graphql) | app | Resolver `GraphQL\Mutations\MoveTaskToTodo` | – (stays in the planner) | – | – |
| `Mutation.deleteTask` (mutations.graphql) | app | Resolver `GraphQL\Mutations\DeleteTask` | – (stays in the planner) | – | – |
| `Mutation.addComment` (mutations.graphql) | app | Resolver `GraphQL\Mutations\AddComment` | – (stays in the planner) | – | – |
| `Mutation.updateComment` (mutations.graphql) | app | returns `Comment` | – (stays in the planner) | – | – |
| `Mutation.deleteComment` (mutations.graphql) | app | Resolver `GraphQL\Mutations\DeleteComment` | – (stays in the planner) | – | – |
| `Mutation.restoreFromTrash` (mutations.graphql) | mixed | Resolver `GraphQL\Mutations\TrashMutations`. Split: trash in core with registered kinds (project, task, document …) | split | – | K6 |
| `Mutation.purgeFromTrash` (mutations.graphql) | mixed | Resolver `GraphQL\Mutations\TrashMutations`. Split: trash in core with registered kinds (project, task, document …) | split | – | K6 |
| `Mutation.emptyProjectTrash` (mutations.graphql) | mixed | Resolver `GraphQL\Mutations\TrashMutations`. Split: trash in core with registered kinds (project, task, document …) | split | – | K6 |
| `Mutation.createDocument` (mutations.graphql) | app | Resolver `GraphQL\Mutations\DocumentMutations` | – (stays in the planner) | – | – |
| `Mutation.updateDocument` (mutations.graphql) | app | Resolver `GraphQL\Mutations\DocumentMutations` | – (stays in the planner) | – | – |
| `Mutation.exportDocumentPdf` (mutations.graphql) | app | Resolver `GraphQL\Mutations\DocumentMutations` | – (stays in the planner) | – | – |
| `Mutation.restoreDocumentVersion` (mutations.graphql) | app | Resolver `GraphQL\Mutations\DocumentMutations` | – (stays in the planner) | – | – |
| `Mutation.setDocumentSharing` (mutations.graphql) | app | Resolver `GraphQL\Mutations\DocumentMutations` | – (stays in the planner) | – | – |
| `Mutation.transferDocument` (mutations.graphql) | app | Resolver `GraphQL\Mutations\DocumentMutations` | – (stays in the planner) | – | – |
| `Mutation.deleteDocument` (mutations.graphql) | app | Resolver `GraphQL\Mutations\DocumentMutations` | – (stays in the planner) | – | – |
| `Query.me` (queries.graphql) | mixed | returns `User`. Split: core fields in the kit, app fields as `extend type User` of the app | split | – | K5 |
| `Query.users` (queries.graphql) | mixed | returns `User`. Split: core fields in the kit, app fields as `extend type User` of the app | split | – | K5 |
| `Query.memberCandidates` (queries.graphql) | core | Resolver `GraphQL\Queries\MemberCandidates` | `core` package | – | K6 |
| `Query.projects` (queries.graphql) | app | returns `Project` | – (stays in the planner) | – | – |
| `Query.project` (queries.graphql) | app | returns `Project` | – (stays in the planner) | – | – |
| `Query.projectStatistics` (queries.graphql) | app | Resolver `GraphQL\Queries\ProjectStatistics` | – (stays in the planner) | – | – |
| `Query.milestones` (queries.graphql) | app | returns `Milestone` | – (stays in the planner) | – | – |
| `Query.milestone` (queries.graphql) | app | returns `Milestone` | – (stays in the planner) | – | – |
| `Query.todos` (queries.graphql) | app | returns `Todo` | – (stays in the planner) | – | – |
| `Query.todo` (queries.graphql) | app | returns `Todo` | – (stays in the planner) | – | – |
| `Query.task` (queries.graphql) | app | returns `Task` | – (stays in the planner) | – | – |
| `Query.exportPlan` (queries.graphql) | app | Resolver `GraphQL\Queries\ExportPlan` | – (stays in the planner) | – | – |
| `Query.milestoneVersionOrder` (queries.graphql) | app | Resolver `GraphQL\Queries\MilestoneVersionOrderPlan` | – (stays in the planner) | – | – |
| `Query.kanban` (queries.graphql) | app | Resolver `GraphQL\Queries\Kanban` | – (stays in the planner) | – | – |
| `Query.myTasks` (queries.graphql) | app | returns `Task` | – (stays in the planner) | – | – |
| `Query.dashboard` (queries.graphql) | app | Resolver `GraphQL\Queries\Dashboard` | – (stays in the planner) | – | – |
| `Query.templates` (queries.graphql) | app | Resolver `GraphQL\Queries\Templates` | – (stays in the planner) | – | – |
| `Query.template` (queries.graphql) | app | returns `Template` | – (stays in the planner) | – | – |
| `Query.viewerRights` (queries.graphql) | core | Resolver `GraphQL\Queries\ViewerRights` | `core` package | – | K6 |
| `Query.roles` (queries.graphql) | core | Resolver `GraphQL\Queries\Roles` | `core` package | – | K6 |
| `Query.rights` (queries.graphql) | core | Resolver `GraphQL\Queries\RightsOfScope` | `core` package | – | K6 |
| `Query.roleFunctions` (queries.graphql) | core | Resolver `GraphQL\Queries\RoleFunctions` | `core` package | – | K6 |
| `Query.permissionMatrix` (queries.graphql) | core | Resolver `GraphQL\Queries\PermissionMatrixQuery` | `core` package | – | K6 |
| `Query.ideas` (queries.graphql) | app | returns `Idea` | – (stays in the planner) | – | – |
| `Query.idea` (queries.graphql) | app | Resolver `GraphQL\Queries\IdeaQuery` | – (stays in the planner) | – | – |
| `Query.ideaFilterOptions` (queries.graphql) | app | Resolver `GraphQL\Queries\IdeaFilterOptions` | – (stays in the planner) | – | – |
| `Query.appSettings` (queries.graphql) | core | Resolver `GraphQL\Queries\AppSettings` | `core` package | – | K6 |
| `Query.trash` (queries.graphql) | mixed | Resolver `GraphQL\Queries\Trash`. Split: trash in core with registered kinds (project, task, document …) | split | – | K6 |
| `Query.documents` (queries.graphql) | app | Resolver `GraphQL\Queries\DocumentQueries` | – (stays in the planner) | – | – |
| `Query.document` (queries.graphql) | app | Resolver `GraphQL\Queries\DocumentQueries` | – (stays in the planner) | – | – |
| `Query.documentVersion` (queries.graphql) | app | Resolver `GraphQL\Queries\DocumentQueries` | – (stays in the planner) | – | – |

### Frontend: pages

| Unit | Kind | Reason | Target in the kit | Coupling | Step |
|---|---|---|---|---|---|
| `pages/account-pending.vue` | identity | sign-in, registration, setup | layers/identity | – | K6 |
| `pages/admin/agents/[id].vue` | core | administration: accounts, agents, roles, settings | layers/core | `components/agent/ProjectsSection.vue`, `composables/useCommands.ts`, `utils/share.ts` | K6 |
| `pages/admin/agents/index.vue` | core | administration: accounts, agents, roles, settings | layers/core | `components/rich-text/Editor.vue`, `composables/useCommands.ts` | K6 |
| `pages/admin/agents/templates/[id].vue` | core | administration: accounts, agents, roles, settings | layers/core | – | K6 |
| `pages/admin/oauth-clients.vue` | identity | clients of the sign-in service | layers/identity | – | K6 |
| `pages/admin/roles.vue` | core | administration: accounts, agents, roles, settings | layers/core | `composables/useCommands.ts` | K6 |
| `pages/admin/settings.vue` | core | administration: accounts, agents, roles, settings | layers/core | – | K6 |
| `pages/admin/users.vue` | core | administration: accounts, agents, roles, settings | layers/core | `composables/useCommands.ts` | K6 |
| `pages/assistant.vue` | app | page of the planner | – (stays in the planner) | – | – |
| `pages/billing/billable.vue` | app | billing (optional module) | billing module (later) | – | – |
| `pages/billing/customers/[id].vue` | app | billing (optional module) | billing module (later) | – | – |
| `pages/billing/customers/index.vue` | app | billing (optional module) | billing module (later) | – | – |
| `pages/billing/index.vue` | app | billing (optional module) | billing module (later) | – | – |
| `pages/billing/invoices/[id].vue` | app | billing (optional module) | billing module (later) | – | – |
| `pages/billing/invoices/index.vue` | app | billing (optional module) | billing module (later) | – | – |
| `pages/billing/settings.vue` | app | billing (optional module) | billing module (later) | – | – |
| `pages/forgot-password.vue` | identity | sign-in, registration, setup | layers/identity | – | K6 |
| `pages/help/[id].vue` | mixed | help: flow is core, chapters are the planner’s. Split: help pages in the kit, chapters from the app | split | `components/help/ChapterNav.vue`, `components/help/Toc.vue`, `components/rich-text/View.vue`, `utils/manual.ts`, `utils/share.ts` | H1 |
| `pages/help/index.vue` | mixed | help: flow is core, chapters are the planner’s. Split: help pages in the kit, chapters from the app | split | `utils/manual.ts` | H1 |
| `pages/ideas.vue` | app | page of the planner | – (stays in the planner) | – | – |
| `pages/index.vue` | app | page of the planner | – (stays in the planner) | – | – |
| `pages/invitation.vue` | identity | sign-in, registration, setup | layers/identity | – | K6 |
| `pages/label-sets.vue` | app | page of the planner | – (stays in the planner) | – | – |
| `pages/login.vue` | identity | sign-in, registration, setup | layers/identity | – | K6 |
| `pages/my-tasks.vue` | app | page of the planner | – (stays in the planner) | – | – |
| `pages/oauth/authorize.vue` | identity | sign-in service | layers/identity | – | K6 |
| `pages/oauth/consent.vue` | identity | sign-in service | layers/identity | – | K6 |
| `pages/profile.vue` | core | profile | layers/core | – | K6 |
| `pages/projects/[id].vue` | app | page of the planner | – (stays in the planner) | – | – |
| `pages/projects/[id]/documents/[docId]/history.vue` | app | page of the planner | – (stays in the planner) | – | – |
| `pages/projects/[id]/documents/[docId]/index.vue` | app | page of the planner | – (stays in the planner) | – | – |
| `pages/projects/[id]/documents/index.vue` | app | page of the planner | – (stays in the planner) | – | – |
| `pages/projects/[id]/ideas.vue` | app | page of the planner | – (stays in the planner) | – | – |
| `pages/projects/[id]/index.vue` | app | page of the planner | – (stays in the planner) | – | – |
| `pages/projects/[id]/kanban.vue` | app | page of the planner | – (stays in the planner) | – | – |
| `pages/projects/[id]/members.vue` | app | page of the planner | – (stays in the planner) | – | – |
| `pages/projects/[id]/settings.vue` | app | page of the planner | – (stays in the planner) | – | – |
| `pages/projects/[id]/statistics.vue` | app | page of the planner | – (stays in the planner) | – | – |
| `pages/projects/[id]/todos.vue` | app | page of the planner | – (stays in the planner) | – | – |
| `pages/projects/[id]/trash.vue` | app | page of the planner | – (stays in the planner) | – | – |
| `pages/projects/index.vue` | app | page of the planner | – (stays in the planner) | – | – |
| `pages/register.vue` | identity | sign-in, registration, setup | layers/identity | – | K6 |
| `pages/reset-password.vue` | identity | sign-in, registration, setup | layers/identity | – | K6 |
| `pages/setup-security.vue` | identity | sign-in, registration, setup | layers/identity | – | K6 |
| `pages/system/db.vue` | core | system: status, version, database, rights | layers/core | – | K6 |
| `pages/system/db/[table].vue` | core | system: status, version, database, rights | layers/core | – | K6 |
| `pages/system/db/index.vue` | core | system: status, version, database, rights | layers/core | – | K6 |
| `pages/system/rechte.vue` | core | system: status, version, database, rights | layers/core | – | K6 |
| `pages/system/status.vue` | core | system: status, version, database, rights | layers/core | – | K6 |
| `pages/system/version.vue` | core | system: status, version, database, rights | layers/core | – | K6 |
| `pages/templates.vue` | app | page of the planner | – (stays in the planner) | – | – |
| `pages/trash.vue` | mixed | trash (global). Split: trash with registered kinds | split | `components/trash/List.vue`, `composables/useTrashRestore.ts`, `graphql/trash.ts` | K6 |
| `pages/verify-email.vue` | identity | sign-in, registration, setup | layers/identity | – | K6 |

### Frontend: components

| Unit | Kind | Reason | Target in the kit | Coupling | Step |
|---|---|---|---|---|---|
| `components/ActionMenu.vue` | core | UI building block | layers/core | – | K6 |
| `components/AgentBadge.vue` | core | UI building block | layers/core | – | K6 |
| `components/AppCallout.vue` | core | UI building block | layers/core | – | K6 |
| `components/AppDialog.vue` | core | UI building block | layers/core | – | K6 |
| `components/AppDrawer.vue` | core | UI building block | layers/core | – | K6 |
| `components/AppLogo.vue` | core | UI building block | layers/core | – | K6 |
| `components/ColorModeSelect.vue` | core | UI building block | layers/core | – | K6 |
| `components/ColorModeSwitch.vue` | core | UI building block | layers/core | – | K6 |
| `components/ConfirmModal.vue` | core | UI building block | layers/core | – | K6 |
| `components/DueDate.vue` | app | building block of the planner | – (stays in the planner) | – | – |
| `components/EmptyState.vue` | core | UI building block | layers/core | `components/ItemIcon.vue` | K6 |
| `components/ItemIcon.vue` | app | building block of the planner | – (stays in the planner) | – | – |
| `components/LabelPicker.vue` | app | building block of the planner | – (stays in the planner) | – | – |
| `components/LoadingState.vue` | core | UI building block | layers/core | – | K6 |
| `components/LocaleSwitch.vue` | core | UI building block | layers/core | – | K6 |
| `components/MilestoneNumber.vue` | app | building block of the planner | – (stays in the planner) | – | – |
| `components/NavList.vue` | core | UI building block | layers/core | `components/ItemIcon.vue` | K6 |
| `components/PageFrame.vue` | core | UI building block | layers/core | – | K6 |
| `components/PasswordConfirmField.vue` | core | UI building block | layers/core | – | K6 |
| `components/PasswordPromptModal.vue` | core | UI building block | layers/core | – | K6 |
| `components/ProjectFilter.vue` | app | building block of the planner | – (stays in the planner) | – | – |
| `components/ProjectTabs.vue` | app | building block of the planner | – (stays in the planner) | – | – |
| `components/SidebarProjectList.vue` | app | building block of the planner | – (stays in the planner) | – | – |
| `components/StatusBadge.vue` | app | building block of the planner | – (stays in the planner) | – | – |
| `components/StepTimeline.vue` | core | UI building block | layers/core | – | K6 |
| `components/TabLabel.vue` | core | UI building block | layers/core | – | K6 |
| `components/TaskLabels.vue` | app | building block of the planner | – (stays in the planner) | – | – |
| `components/UserAvatar.vue` | core | UI building block | layers/core | – | K6 |
| `components/UserAvatarGroup.vue` | core | UI building block | layers/core | – | K6 |
| `components/UserLine.vue` | core | UI building block | layers/core | – | K6 |
| `components/VersionBadge.vue` | core | UI building block | layers/core | – | K6 |
| `components/admin/OAuthClientFormModal.vue` | identity | sign-in service, approval | layers/identity | – | K6 |
| `components/admin/PendingUsers.vue` | identity | sign-in service, approval | layers/identity | – | K6 |
| `components/admin/UserFormModal.vue` | core | administration | layers/core | – | K6 |
| `components/agent/AccessSection.vue` | core | agents | layers/core | `utils/share.ts` | K6 |
| `components/agent/CreateDialog.vue` | core | agents | layers/core | `components/agent/ProjectList.vue`, `utils/share.ts` | K6 |
| `components/agent/LaunchSteps.vue` | core | agents | layers/core | `utils/manual.ts`, `utils/share.ts` | K6 |
| `components/agent/List.vue` | core | agents | layers/core | – | K6 |
| `components/agent/PersonaForm.vue` | core | agents | layers/core | `components/rich-text/Editor.vue` | K6 |
| `components/agent/ProjectList.vue` | mixed | agent: assign projects. Split: areas through the contract | split | – | K6 |
| `components/agent/ProjectsSection.vue` | mixed | agent: assign projects. Split: areas through the contract | split | `components/agent/ProjectList.vue` | K6 |
| `components/agent/Row.vue` | core | agents | layers/core | `utils/share.ts` | K6 |
| `components/agent/TemplateCard.vue` | core | agents | layers/core | – | K6 |
| `components/assistant/Chat.vue` | app | building block of the planner | – (stays in the planner) | – | – |
| `components/assistant/PlanPreview.vue` | app | building block of the planner | – (stays in the planner) | – | – |
| `components/auth/ResendVerification.vue` | identity | sign-in, 2FA, passkeys | layers/identity | – | K6 |
| `components/auth/SetPasswordForm.vue` | identity | sign-in, 2FA, passkeys | layers/identity | – | K6 |
| `components/billing/CustomerFormModal.vue` | app | billing (optional module) | billing module (later) | – | – |
| `components/billing/InvoiceStatusBadge.vue` | app | billing (optional module) | billing module (later) | – | – |
| `components/billing/LetterheadCard.vue` | core | letterhead, sender (PDF frame) | layers/core | `composables/useBillingPdf.ts`, `graphql/billing.ts` | K6 |
| `components/billing/SenderCard.vue` | core | letterhead, sender (PDF frame) | layers/core | `graphql/billing.ts` | K6 |
| `components/command/CommandPalette.vue` | mixed | command palette: flow is core, commands are the planner’s. Split: palette in the kit, the app registers its commands | split | `composables/useCommands.ts`, `composables/useViewMode.ts`, `composables/useZen.ts`, `graphql/projects.ts`, `utils/commands.ts` | K4 |
| `components/document/ConflictDialog.vue` | app | building block of the planner | – (stays in the planner) | – | – |
| `components/document/CreateDialog.vue` | app | building block of the planner | – (stays in the planner) | – | – |
| `components/document/Diff.vue` | app | building block of the planner | – (stays in the planner) | – | – |
| `components/document/ExportMenu.vue` | app | building block of the planner | – (stays in the planner) | – | – |
| `components/document/ShareDialog.vue` | app | building block of the planner | – (stays in the planner) | – | – |
| `components/document/TransferDialog.vue` | app | building block of the planner | – (stays in the planner) | – | – |
| `components/form/Checkbox.vue` | core | form building block | layers/core | – | K6 |
| `components/form/Field.vue` | core | form building block | layers/core | – | K6 |
| `components/form/Input.vue` | core | form building block | layers/core | – | K6 |
| `components/form/Otp.vue` | core | form building block | layers/core | – | K6 |
| `components/form/PersonSelect.vue` | core | person picker | layers/core | – | K6 |
| `components/form/Select.vue` | core | form building block | layers/core | – | K6 |
| `components/form/Switch.vue` | core | form building block | layers/core | – | K6 |
| `components/form/Textarea.vue` | core | form building block | layers/core | – | K6 |
| `components/help/ChapterNav.vue` | mixed | help: chapter navigation. Split: navigation in the kit, chapters from the app | split | `components/help/Toc.vue`, `utils/manual.ts` | H1 |
| `components/help/Toc.vue` | mixed | help: chapter navigation. Split: navigation in the kit, chapters from the app | split | `utils/manual.ts` | H1 |
| `components/icon/Picker.vue` | core | icon picker | layers/core | `components/ItemIcon.vue` | K6 |
| `components/idea/AdoptDialog.vue` | app | building block of the planner | – (stays in the planner) | – | – |
| `components/idea/List.vue` | app | building block of the planner | – (stays in the planner) | – | – |
| `components/item/FormModal.vue` | app | building block of the planner | – (stays in the planner) | – | – |
| `components/label/Editor.vue` | app | building block of the planner | – (stays in the planner) | – | – |
| `components/planer/FileCard.vue` | app | building block of the planner | – (stays in the planner) | – | – |
| `components/planer/ImportModal.vue` | app | building block of the planner | – (stays in the planner) | – | – |
| `components/planer/Mark.vue` | app | building block of the planner | – (stays in the planner) | – | – |
| `components/planer/Tree.vue` | app | building block of the planner | – (stays in the planner) | – | – |
| `components/planer/WebhookCard.vue` | app | building block of the planner | – (stays in the planner) | – | – |
| `components/profile/AvatarCard.vue` | core | profile | layers/core | – | K6 |
| `components/profile/ClaudeAccessCard.vue` | core | profile | layers/core | – | K6 |
| `components/profile/DetailsForm.vue` | core | profile | layers/core | – | K6 |
| `components/profile/PasswordForm.vue` | identity | password, security | layers/identity | – | K6 |
| `components/profile/SecurityCard.vue` | identity | password, security | layers/identity | – | K6 |
| `components/project/AiContextCard.vue` | app | building block of the planner | – (stays in the planner) | – | – |
| `components/project/BillingCard.vue` | app | building block of the planner | – (stays in the planner) | – | – |
| `components/project/CreateModal.vue` | app | building block of the planner | – (stays in the planner) | – | – |
| `components/project/DetailsForm.vue` | app | building block of the planner | – (stays in the planner) | – | – |
| `components/project/Grid.vue` | app | building block of the planner | – (stays in the planner) | – | – |
| `components/project/LabelsCard.vue` | app | building block of the planner | – (stays in the planner) | – | – |
| `components/project/LabelsFormModal.vue` | app | building block of the planner | – (stays in the planner) | – | – |
| `components/project/MemberAddFields.vue` | app | building block of the planner | – (stays in the planner) | – | – |
| `components/project/MembersCard.vue` | app | building block of the planner | – (stays in the planner) | – | – |
| `components/project/TemplateLabelsModal.vue` | app | building block of the planner | – (stays in the planner) | – | – |
| `components/project/Timeline.vue` | app | building block of the planner | – (stays in the planner) | – | – |
| `components/project/TimelineMilestone.vue` | app | building block of the planner | – (stays in the planner) | – | – |
| `components/project/TimelineMilestoneHead.vue` | app | building block of the planner | – (stays in the planner) | – | – |
| `components/project/TimelineTask.vue` | app | building block of the planner | – (stays in the planner) | – | – |
| `components/project/VersionOrderDialog.vue` | app | building block of the planner | – (stays in the planner) | – | – |
| `components/rich-text/Editor.vue` | app | building block of the planner | – (stays in the planner) | – | – |
| `components/rich-text/LinkPopover.vue` | app | building block of the planner | – (stays in the planner) | – | – |
| `components/rich-text/View.vue` | app | building block of the planner | – (stays in the planner) | – | – |
| `components/role/Filters.vue` | core | roles and rights | layers/core | – | K6 |
| `components/role/FormModal.vue` | core | roles and rights | layers/core | – | K6 |
| `components/role/FunctionFormModal.vue` | core | roles and rights | layers/core | – | K6 |
| `components/role/FunctionList.vue` | core | roles and rights | layers/core | – | K6 |
| `components/role/Highlight.vue` | core | roles and rights | layers/core | – | K6 |
| `components/role/RightGroups.vue` | core | roles and rights | layers/core | – | K6 |
| `components/role/RightsMatrix.vue` | core | roles and rights | layers/core | – | K6 |
| `components/role/RoleList.vue` | core | roles and rights | layers/core | – | K6 |
| `components/security/PasskeyAdd.vue` | identity | sign-in, 2FA, passkeys | layers/identity | – | K6 |
| `components/security/RecoveryCodes.vue` | identity | sign-in, 2FA, passkeys | layers/identity | – | K6 |
| `components/security/TwoFactorSetup.vue` | identity | sign-in, 2FA, passkeys | layers/identity | – | K6 |
| `components/task/Card.vue` | app | building block of the planner | – (stays in the planner) | – | – |
| `components/task/Comments.vue` | app | building block of the planner | – (stays in the planner) | – | – |
| `components/task/CommitField.vue` | app | building block of the planner | – (stays in the planner) | – | – |
| `components/task/CommitList.vue` | app | building block of the planner | – (stays in the planner) | – | – |
| `components/task/Detail.vue` | app | building block of the planner | – (stays in the planner) | – | – |
| `components/task/FormModal.vue` | app | building block of the planner | – (stays in the planner) | – | – |
| `components/task/ShareSection.vue` | app | building block of the planner | – (stays in the planner) | – | – |
| `components/template/FormModal.vue` | app | building block of the planner | – (stays in the planner) | – | – |
| `components/todo/Focus.vue` | app | building block of the planner | – (stays in the planner) | – | – |
| `components/trash/List.vue` | mixed | trash list. Split: list with registered kinds | split | `components/ItemIcon.vue`, `utils/trash.ts` | K6 |
| `components/zen/MoodDrawer.vue` | mixed | zen view: frame is core, contents are app. Split: zen frame into the kit part (after K4) | split | `composables/useCommands.ts`, `composables/useZenMood.ts` | K4 |
| `components/zen/ZenShell.vue` | mixed | zen view: frame is core, contents are app. Split: zen frame into the kit part (after K4) | split | `composables/useCommands.ts`, `graphql/zen.ts` | K4 |

### Frontend: composables

| Unit | Kind | Reason | Target in the kit | Coupling | Step |
|---|---|---|---|---|---|
| `composables/useAccountFlow.ts` | identity | sign-in and security | layers/identity | – | K6 |
| `composables/useApiBase.ts` | core | general helper | layers/core | – | K6 |
| `composables/useAssigneeChoice.ts` | app | helper of the planner | – (stays in the planner) | – | – |
| `composables/useBillingPdf.ts` | app | helper of the planner | – (stays in the planner) | – | – |
| `composables/useBuildInfo.ts` | core | general helper | layers/core | – | K6 |
| `composables/useColorScheme.ts` | core | general helper | layers/core | – | K6 |
| `composables/useCommands.ts` | mixed | palette, shortcuts, zen: flow is core, contents are app. Split: flow in the kit, the app registers its entries | split | `utils/commands.ts` | K4 |
| `composables/useConfirmedDelete.ts` | core | general helper | layers/core | – | K6 |
| `composables/useDebouncedRef.ts` | core | general helper | layers/core | – | K6 |
| `composables/useDelete.ts` | core | general helper | layers/core | `composables/useTrashRestore.ts` | K6 |
| `composables/useDocumentExport.ts` | app | helper of the planner | – (stays in the planner) | – | – |
| `composables/useGraphqlForm.ts` | core | general helper | layers/core | – | K6 |
| `composables/useLocalDraft.ts` | core | general helper | layers/core | – | K6 |
| `composables/useMemberChoice.ts` | core | general helper | layers/core | – | K6 |
| `composables/useOpenMilestones.ts` | app | helper of the planner | – (stays in the planner) | – | – |
| `composables/usePasswordPrompt.ts` | core | general helper | layers/core | – | K6 |
| `composables/usePasswordStep.ts` | identity | sign-in and security | layers/identity | – | K6 |
| `composables/useProject.ts` | app | helper of the planner | – (stays in the planner) | – | – |
| `composables/useProjectCreate.ts` | app | helper of the planner | – (stays in the planner) | – | – |
| `composables/useProjectMutation.ts` | app | helper of the planner | – (stays in the planner) | – | – |
| `composables/useProjectRevision.ts` | app | helper of the planner | – (stays in the planner) | – | – |
| `composables/useRoleFilters.ts` | core | general helper | layers/core | – | K6 |
| `composables/useRoleSettings.ts` | core | general helper | layers/core | – | K6 |
| `composables/useRoles.ts` | core | general helper | layers/core | – | K6 |
| `composables/useScrollEdges.ts` | core | general helper | layers/core | – | K6 |
| `composables/useSecurity.ts` | identity | sign-in and security | layers/identity | – | K6 |
| `composables/useServerForm.ts` | core | general helper | layers/core | – | K6 |
| `composables/useSpeechInput.ts` | core | general helper | layers/core | – | K6 |
| `composables/useStoredSwitch.ts` | core | general helper | layers/core | – | K6 |
| `composables/useTemplateRefresh.ts` | app | helper of the planner | – (stays in the planner) | – | – |
| `composables/useToast.ts` | core | general helper | layers/core | – | K6 |
| `composables/useTrashRestore.ts` | app | helper of the planner | – (stays in the planner) | – | – |
| `composables/useUnsavedChanges.ts` | core | general helper | layers/core | – | K6 |
| `composables/useViewMode.ts` | mixed | palette, shortcuts, zen: flow is core, contents are app. Split: flow in the kit, the app registers its entries | split | – | K4 |
| `composables/useViewShortcuts.ts` | mixed | palette, shortcuts, zen: flow is core, contents are app. Split: flow in the kit, the app registers its entries | split | `composables/useCommands.ts`, `composables/useViewMode.ts` | K4 |
| `composables/useViewer.ts` | core | general helper | layers/core | `utils/assistant-storage.ts` | K6 |
| `composables/useVisibleOnce.ts` | core | general helper | layers/core | – | K6 |
| `composables/useZen.ts` | mixed | palette, shortcuts, zen: flow is core, contents are app. Split: flow in the kit, the app registers its entries | split | `composables/useViewMode.ts`, `graphql/projects.ts`, `utils/zen-area.ts` | K4 |
| `composables/useZenMood.ts` | mixed | palette, shortcuts, zen: flow is core, contents are app. Split: flow in the kit, the app registers its entries | split | – | K4 |

### Frontend: utils

| Unit | Kind | Reason | Target in the kit | Coupling | Step |
|---|---|---|---|---|---|
| `utils/account-outcome.ts` | identity | outcome of the sign-in | layers/identity | – | K6 |
| `utils/agent-access.ts` | core | general helper | layers/core | – | K6 |
| `utils/agents.ts` | core | general helper | layers/core | – | K6 |
| `utils/ai-context.ts` | app | helper of the planner | – (stays in the planner) | – | – |
| `utils/api-base.ts` | core | general helper | layers/core | – | K6 |
| `utils/api.ts` | core | general helper | layers/core | – | K6 |
| `utils/assistant-storage.ts` | app | helper of the planner | – (stays in the planner) | – | – |
| `utils/assistant.ts` | app | helper of the planner | – (stays in the planner) | – | – |
| `utils/avatar.ts` | core | general helper | layers/core | – | K6 |
| `utils/build-info.ts` | core | general helper | layers/core | – | K6 |
| `utils/claude.ts` | core | general helper | layers/core | – | K6 |
| `utils/commands.ts` | mixed | commands or zen areas of the planner. Split: registration in the kit, entries from the app | split | – | K4 |
| `utils/dates.ts` | core | general helper | layers/core | – | K6 |
| `utils/db-schema.ts` | core | general helper | layers/core | – | K6 |
| `utils/device-name.ts` | core | general helper | layers/core | – | K6 |
| `utils/document-diff.ts` | app | helper of the planner | – (stays in the planner) | – | – |
| `utils/focus.ts` | core | general helper | layers/core | – | K6 |
| `utils/icon-search.ts` | core | general helper | layers/core | – | K6 |
| `utils/kanban.ts` | app | helper of the planner | – (stays in the planner) | – | – |
| `utils/labels.ts` | app | helper of the planner | – (stays in the planner) | – | – |
| `utils/letterhead-guide.ts` | core | general helper | layers/core | – | K6 |
| `utils/manual.ts` | mixed | manual data in the app. Split: loader in the kit, data from the app | split | – | H1 |
| `utils/milestone-price.ts` | app | helper of the planner | – (stays in the planner) | – | – |
| `utils/money.ts` | app | helper of the planner | – (stays in the planner) | – | – |
| `utils/names.ts` | core | general helper | layers/core | – | K6 |
| `utils/planer-revision.ts` | app | helper of the planner | – (stays in the planner) | – | – |
| `utils/planer.ts` | app | helper of the planner | – (stays in the planner) | – | – |
| `utils/project-filter.ts` | app | helper of the planner | – (stays in the planner) | – | – |
| `utils/rich-text.ts` | app | helper of the planner | – (stays in the planner) | – | – |
| `utils/role-rights.ts` | core | general helper | layers/core | – | K6 |
| `utils/route-rights.ts` | core | general helper | layers/core | – | K6 |
| `utils/scroll-edges.ts` | core | general helper | layers/core | – | K6 |
| `utils/share.ts` | app | helper of the planner | – (stays in the planner) | – | – |
| `utils/shortcuts.ts` | core | general helper | layers/core | – | K6 |
| `utils/steingarten.ts` | core | general helper | layers/core | – | K6 |
| `utils/text-search.ts` | core | general helper | layers/core | – | K6 |
| `utils/trash.ts` | app | helper of the planner | – (stays in the planner) | – | – |
| `utils/versions.ts` | core | general helper | layers/core | – | K6 |
| `utils/wa-icons.ts` | core | general helper | layers/core | – | K6 |
| `utils/zen-area.ts` | mixed | commands or zen areas of the planner. Split: registration in the kit, entries from the app | split | – | K4 |

### Frontend: queries (graphql/*.ts)

| Unit | Kind | Reason | Target in the kit | Coupling | Step |
|---|---|---|---|---|---|
| `graphql/admin.ts` | core | core queries | layers/core | – | K5 |
| `graphql/agents.ts` | core | core queries | layers/core | – | K5 |
| `graphql/aicontext.ts` | app | queries of the planner | – (stays in the planner) | – | – |
| `graphql/assistant.ts` | app | queries of the planner | – (stays in the planner) | – | – |
| `graphql/billing.ts` | app | queries of the planner | – (stays in the planner) | – | – |
| `graphql/dashboard.ts` | app | queries of the planner | – (stays in the planner) | – | – |
| `graphql/documents.ts` | app | queries of the planner | – (stays in the planner) | – | – |
| `graphql/ideas.ts` | app | queries of the planner | – (stays in the planner) | – | – |
| `graphql/labels.ts` | app | queries of the planner | – (stays in the planner) | – | – |
| `graphql/planer.ts` | app | queries of the planner | – (stays in the planner) | – | – |
| `graphql/profile.ts` | core | core queries | layers/core | – | K5 |
| `graphql/project.ts` | app | queries of the planner | – (stays in the planner) | – | – |
| `graphql/projects.ts` | app | queries of the planner | – (stays in the planner) | – | – |
| `graphql/rights.ts` | core | core queries | layers/core | – | K5 |
| `graphql/roles.ts` | core | core queries | layers/core | – | K5 |
| `graphql/security.ts` | core | core queries | layers/core | – | K5 |
| `graphql/settings.ts` | core | core queries | layers/core | – | K5 |
| `graphql/statistics.ts` | app | queries of the planner | – (stays in the planner) | – | – |
| `graphql/task.ts` | app | queries of the planner | – (stays in the planner) | – | – |
| `graphql/trash.ts` | app | queries of the planner | – (stays in the planner) | – | – |
| `graphql/viewer.ts` | core | core queries | layers/core | – | K5 |
| `graphql/zen.ts` | app | queries of the planner | – (stays in the planner) | – | – |

### Frontend: layouts, plugins, middleware, CSS

| Unit | Kind | Reason | Target in the kit | Coupling | Step |
|---|---|---|---|---|---|
| `app.vue` | core | root of the app | layers/core | – | K6 |
| `assets/css/animations.css` | core | base style, theme | layers/core | – | K6 |
| `assets/css/base.css` | core | base style, theme | layers/core | – | K6 |
| `assets/css/rich-text.css` | app | style of the planner (RichText) | – (stays in the planner) | – | – |
| `assets/css/webawesome.css` | core | base style, theme | layers/core | – | K6 |
| `assets/css/zen.css` | mixed | zen style. Split: with zen | split | – | K4 |
| `error.vue` | core | root of the app | layers/core | – | K6 |
| `layouts/auth.vue` | identity | frame of the sign-in pages | layers/identity | – | K6 |
| `layouts/default.vue` | mixed | shell with a hard-wired menu and project list. Split: shell in the kit renders menu data, the app registers entries and the project list | split | `components/SidebarProjectList.vue`, `components/project/CreateModal.vue`, `components/zen/MoodDrawer.vue`, `composables/useCommands.ts`, `composables/useProjectCreate.ts`, `composables/useViewMode.ts`, `composables/useViewShortcuts.ts`, `composables/useZen.ts`, `graphql/ideas.ts`, `graphql/trash.ts` | K4 |
| `middleware/auth.global.ts` | core | sign-in and rights per route | layers/core | – | K6 |
| `middleware/rights.global.ts` | core | sign-in and rights per route | layers/core | – | K6 |
| `plugins/api-errors.ts` | core | API, errors, Web Awesome | layers/core | – | K6 |
| `plugins/api.ts` | core | API, errors, Web Awesome | layers/core | `utils/trash.ts` | K6 |
| `plugins/view-mode.ts` | mixed | view mode or zen colours. Split: split with zen and view mode | split | `composables/useViewMode.ts` | K4 |
| `plugins/webawesome.client.ts` | core | API, errors, Web Awesome | layers/core | – | K6 |
| `plugins/zen-colors.ts` | mixed | view mode or zen colours. Split: split with zen and view mode | split | `composables/useViewMode.ts`, `composables/useZenMood.ts` | K4 |

### Frontend: language keys (de.json, en.json)

| Unit | Kind | Reason | Target in the kit | Coupling | Step |
|---|---|---|---|---|---|
| `app.*` (4) | core | core text | layers/core | – | K6 |
| `nav.*` (25) | core | core text | layers/core | – | K6 |
| `settings.*` (41) | core | core text | layers/core | – | K6 |
| `dashboard.*` (11) | app | text of the planner | – (stays in the planner) | – | – |
| `projectFilter.*` (2) | app | text of the planner | – (stays in the planner) | – | – |
| `error.*` (4) | core | core text | layers/core | – | K6 |
| `apiError.*` (5) | core | core text | layers/core | – | K6 |
| `auth.*` (83) | identity | sign-in, security | layers/identity | – | K6 |
| `projects.*` (26) | app | text of the planner | – (stays in the planner) | – | – |
| `status.*` (6) | core | core text | layers/core | – | K6 |
| `role.*` (4) | core | core text | layers/core | – | K6 |
| `locale.*` (2) | core | core text | layers/core | – | K6 |
| `due.*` (1) | app | text of the planner | – (stays in the planner) | – | – |
| `common.*` (9) | core | core text | layers/core | – | K6 |
| `project.*` (102) | app | text of the planner | – (stays in the planner) | – | – |
| `todos.*` (5) | app | text of the planner | – (stays in the planner) | – | – |
| `item.*` (15) | app | text of the planner | – (stays in the planner) | – | – |
| `richText.*` (31) | app | text of the planner | – (stays in the planner) | – | – |
| `icons.*` (9) | core | core text | layers/core | – | K6 |
| `kanban.*` (12) | app | text of the planner | – (stays in the planner) | – | – |
| `task.*` (55) | app | text of the planner | – (stays in the planner) | – | – |
| `agents.*` (200) | core | core text | layers/core | – | K6 |
| `agent.*` (2) | core | core text | layers/core | – | K6 |
| `comments.*` (6) | app | text of the planner | – (stays in the planner) | – | – |
| `myTasks.*` (4) | app | text of the planner | – (stays in the planner) | – | – |
| `profile.*` (20) | core | core text | layers/core | – | K6 |
| `security.*` (46) | identity | sign-in, security | layers/identity | – | K6 |
| `admin.*` (134) | core | core text | layers/core | – | K6 |
| `claude.*` (23) | core | core text | layers/core | – | K6 |
| `assistant.*` (70) | app | text of the planner | – (stays in the planner) | – | – |
| `labels.*` (64) | app | text of the planner | – (stays in the planner) | – | – |
| `templates.*` (26) | app | text of the planner | – (stays in the planner) | – | – |
| `userRole.*` (5) | core | core text | layers/core | – | K6 |
| `activity.*` (6) | core | core text | layers/core | – | K6 |
| `systemStatus.*` (20) | core | core text | layers/core | – | K6 |
| `systemVersion.*` (12) | core | core text | layers/core | – | K6 |
| `db.*` (436) | core | core text | layers/core | – | K6 |
| `doc.*` (2) | app | text of the planner | – (stays in the planner) | – | – |
| `rights.*` (58) | core | core text | layers/core | – | K6 |
| `roleSettings.*` (102) | core | core text | layers/core | – | K6 |
| `release.*` (3) | app | text of the planner | – (stays in the planner) | – | – |
| `trash.*` (37) | mixed | trash. Split: split with the trash | split | – | K6 |
| `planer.*` (98) | app | text of the planner | – (stays in the planner) | – | – |
| `ideas.*` (82) | app | text of the planner | – (stays in the planner) | – | – |
| `aiContext.*` (16) | app | text of the planner | – (stays in the planner) | – | – |
| `zen.*` (27) | mixed | zen view. Split: frame in the kit, contents of the app | split | – | K4 |
| `command.*` (8) | mixed | command palette. Split: palette in the kit, commands of the app | split | – | K4 |
| `documents.*` (92) | app | text of the planner | – (stays in the planner) | – | – |
| `oauth.*` (16) | identity | sign-in, security | layers/identity | – | K6 |
| `help.*` (40) | mixed | help. Split: flow in the kit, chapter texts of the app | split | – | H1 |
| `billing.*` (176) | app | billing (optional module) | – (stays in the planner) | – | – |
| `build.*` (7) | core | core text | layers/core | – | K6 |

### Manual: couplings

| Unit | Kind | Reason | Target in the kit | Coupling | Step |
|---|---|---|---|---|---|
| H-1 · One source for all chapters: `handbuch/de`, `handbuch/en` (header `scope: core` or `app`), built by `frontend/scripts/manual.mjs` into `app/data/manual/*.json` and `public/manual/` | mixed | core chapters (sign in, create an agent …) and planner chapters sit together and are built together. Split: build script and core chapters in the kit (neutral with `{{app:name}}`, H4), app chapters in its repo; the script reads both sources | split | – | H1 |
| H-2 · `manual.mjs` reads the labels from `frontend/i18n/locales/<lang>.json` | mixed | one language file for core and app: a kit chapter depends on keys of the planner. Split: kit chapters only with keys of `layers/core`; after the language files are split (K6) | split | – | H1 |
| H-3 · Chapters name pages, rights (`Right`), MCP tools and commands; `pages/help/[id].vue` resolves them with `rightEnum` and shows the text with `RichTextView` | mixed | the help page (core) knows the rights enum with app rights and the RichText of the planner. Split: rights through the registration (K2), the text view as a kit building block | split | – | H1 |
| H-4 · Help anchors `data-help` and the event `help:done` in app components (BillingCard, Idea List, CommitList, Kanban) and in core (Version); `agent/LaunchSteps.vue` reads chapters directly | mixed | anchors are a core pattern, the ids belong to each part. Split: mechanism (anchor, event, tips) in the kit, ids and tips per part | split | – | H2 |

### Zen and command palette

| Unit | Kind | Reason | Target in the kit | Coupling | Step |
|---|---|---|---|---|---|
| Zen view: `components/zen/ZenShell.vue`, `MoodDrawer.vue`, `composables/useZen.ts`, `useZenMood.ts`, `utils/zen-area.ts`, `plugins/zen-colors.ts`, `assets/css/zen.css`, keys `zen.*` | mixed | frame, mood and colours (`utils/steingarten.ts`) are general; which areas exist (project, Kanban, todo) and `graphql/zen.ts` (project name) are app. Split: zen frame into the kit part after K4, the app registers its areas | split | – | K4 |
| Command palette: `components/command/CommandPalette.vue`, `composables/useCommands.ts`, `useViewShortcuts.ts`, `utils/commands.ts` (20 entries), `utils/shortcuts.ts`, keys `command.*` | mixed | palette, search and shortcuts are general; the commands (create project, switch view, Kanban …) and `graphql/projects.ts` are app. Split: palette in the kit, commands as data with a right like the menu entries (K4), the planner registers its own | split | – | K4 |
