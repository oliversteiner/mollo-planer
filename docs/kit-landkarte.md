# Kit map: core, identity and app

Status: 2026-12-17, Auftrag 123 (K1, replaces step R1 of Auftrag 44). Concept: `docs/starter-kit.md`. Nothing has been moved; this page only rates what exists.

K2a (Auftrag 125, 2026-12-26): areas have a contract (`Core\Rights\RightsScope`), the rows and numbers it touches are updated; units added since 2026-12-17 by other work are not counted yet.

K2b (Auftrag 125, 2026-12-26): the rights are split. The base has its own (`Core\Rights\CoreRight`), the planner registers its rights (`Enums\Right`) in `Core\Rights\RightsCatalog` through `Support\PlannerRights`. The GraphQL enum `Right` is unchanged; splitting the schema is K5.

K2c (Auftrag 125, 2026-12-26): agents know their areas only through `Core\Agents\AgentAreas` (in the planner: `Services\ProjectAgentAreas`). Nothing is left for K2; what needs the user split (member search) is K3, the schema types K5, the two agent components K6.

K3a (Auftrag 126, 2026-12-27): `Models\User` holds only the account; what the planner adds is in the trait `Models\Concerns\HasPlannerRelations`. `GraphQL\Queries\MemberCandidates` is core: it knows the area only through `Core\Rights\AreaDirectory` (in the planner: `Services\ProjectAreaDirectory`) and the right to create one only through `RightsCatalog::$createArea`. The cut through `type User` is written down under K5.

K3b (Auftrag 126, 2026-12-27): deleting an account is core (`Services\UserDeletion`, `Observers\UserObserver`, moved with K6). What the app holds for an account, and why it keeps one, it registers through `Core\Accounts\AccountHoldings` (in the planner: `Services\PlannerAccountHoldings`). The app's data still follows the account through its foreign keys, so there is nothing to clean up in code and no event of its own.

K4a (Auftrag 154 A, 2026-12-27): the MCP framework is neutral. The app registers name, version, instructions and tools of its server in `Core\Mcp\McpRegistry` (in the planner: `Mcp\PlannerMcp`, the text is `Mcp\PlannerInstructions`); `Mcp\ServerInstructions` and `Tools\ToolRegistry` only read it.

K4b (Auftrag 154 B, 2026-12-27): the layer `frontend/layers/core` exists. The shell (`AppShell`, `MenuNavigation`, `NavList`) draws the registered menus (`registerMenu`, `useMenu`); the planner registers its entries, the list of the projects and the user menu in `plugins/menu.ts` and fills the slots of the shell in `layouts/default.vue`. The texts of the shell (`nav.main`, `nav.skipToContent`, `auth.userMenu`) are still in the language files of the app and move with K6; palette and zen are the next step.

K4b (Auftrag 155, 2026-12-27): command palette and zen view are in the layer. The app registers entries, headings and its search (`registerCommands`, `registerCommandGroup`, `registerCommandSearch`; in the planner: `plugins/commands.ts`), its content areas and what the address calls an element in focus (`registerZenAreas`, `registerFocusTarget`; `plugins/zen.ts`) and gives the title of the zen frame. What only the planner styles in zen is in `assets/css/zen-planner.css`. The palette and the mood drawer still use `AppDialog`, `AppDrawer` and `FormInput` of the app by their component names; these three and the keys `zen.*` and `command.*` move with K6.

K5 (Auftrag 156, 2026-12-27): the schema is split into files. `backend/graphql/core/` (scalars, accounts, rights, settings, agents, search, pdf) and `backend/graphql/identity/` belong to the kit, the files beside them to the planner. The planner adds its part with `extend type User` and `extend type Agent` (`account.graphql`) and `extend enum Right` (`enums.graphql`). The printed schema is unchanged. `tests/Architecture/SchemaBoundaryTest.php` keeps the line; the one known exception (`RichText` in the agents) is in `core-schema-exceptions.php`. The names with «project» in the types of the agents (`AgentProjectResult`, `AgentLaunchProject`, `projectIds`) stay, because the clients use them; renaming them to areas is a question for K6. The trash stays with the planner until K6.

H1 (Auftrag 157, 2026-12-27): the manual is detached. `frontend/scripts/manual/` (build, inventory, Markdown parser) knows no area, path or right of the planner; they come from `handbuch/config.mjs`. The help asks the registration which rights are of the whole app (`rights(scope: SYSTEM)`). `frontend/tests/unit/manual-detached.test.ts` builds a second app with its own configuration. What is left moves the files or needs the split language files, so it is K6.

Address book (Auftrag 135 A, 2026-12-27): the customers of the billing are contacts of the module `addressbook` now. `App\Core\Addressbook` and `graphql/addressbook/` name nothing of the planner. The table `customers` was renamed to `addressbook_contacts`, ids unchanged. In the planner `Models\Customer` extends `Contact` by its projects, and the names `customers`, `Customer` and their mutations stay for the clients. Who may use contacts say the rights `addressbook.view` and `addressbook.manage` (`Core\Addressbook\AddressbookRight`, 135 C), registered by the app; in the planner `billing.manage` includes both, and agents never have them. The pages of the customers use the layer `frontend/layers/addressbook` with words of their own (135 B).

Activity log (Auftrag 53 A, 2026-12-29): `App\Core\Activity` writes who changed what, when and through which entrance (`docs/protokoll.md`). The app registers its kinds in `Core\Activity\ActivityTypes` and lets its models implement `Recordable`; the base names no model of the app. The column `project_id` refers to the area of the app, in the planner a project.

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
| Backend: classes | 160 | 65 | 235 | 7 | 467 |
| Backend: config | 18 | 2 | 1 | 1 | 22 |
| Backend: language files | 9 | 4 | 12 | 3 | 28 |
| GraphQL: types | 48 | 3 | 110 | 3 | 164 |
| GraphQL: Query and Mutation | 53 | 6 | 109 | 4 | 172 |
| Frontend: pages | 15 | 11 | 26 | 1 | 53 |
| Frontend: components | 64 | 9 | 53 | 3 | 129 |
| Frontend: composables | 29 | 3 | 12 | 0 | 44 |
| Frontend: utils | 29 | 1 | 16 | 0 | 46 |
| Frontend: queries (graphql/*.ts) | 9 | 0 | 14 | 0 | 23 |
| Frontend: layouts, plugins, middleware, CSS | 13 | 1 | 6 | 0 | 20 |
| Frontend: language keys (de.json, en.json) | 26 | 3 | 22 | 2 | 53 |
| Manual: couplings | 1 | 0 | 0 | 3 | 4 |
| Zen and command palette | 2 | 0 | 0 | 0 | 2 |
| **All** | **477** | **108** | **616** | **27** | **1228** |

`App\Core` today: 90 classes (Accounts 14, Addressbook 9, Agents 19, Identity 23, Mcp 2, Pdf 8, Rights 8, Search 7). 24 of them import something outside `App\Core`; 17 of those import something the test counts as the planner (21 imports, all listed in `backend/tests/Architecture/core-exceptions.php`).

## The rule and the test

**Code under `App\Core` uses only `App\Core` and the classes this map rates core or identity.** Everything else is the planner (app or mixed) and may be used from `App\Core` only while it is listed as a known exception.

* Test: `backend/tests/Architecture/CoreBoundaryTest.php` (PHPUnit, suite `Architecture`, runs with `composer test` and `composer test:mariadb`; reads the files with the PHP tokenizer and takes well under a second).
* Allowed outside `App\Core`: `backend/tests/Architecture/core-basis.php`, the classes rated core or identity here that K6 has not moved yet. The test checks that each still exists outside `App\Core` and is rated core or identity on this page.
* Known exceptions: `backend/tests/Architecture/core-exceptions.php`, one entry per class and imported class, with the step that removes it. The test fails on every new import of the planner and on every entry that is no longer needed: the list can only shrink.
* `App\Core\Search`, `App\Core\Push`, `App\Core\Activity`, `App\Core\Admin` and `App\Core\Mcp` start clean: no exceptions there. The test skips a namespace that does not exist yet.
* The classes `App\Core` must not use are, in short: `App\Models\User` (until K6: it holds only the account since K3a, but its imports count as core only when the class is in `App\Core`), `App\Enums\Right` (the rights of the planner; the base has `App\Core\Rights\CoreRight`), `App\Models\Project` and the project membership (agents: through `Core\Agents\AgentAreas`; finding an area and its members: through `Core\Rights\AreaDirectory`), all of `App\Planer`, `App\Assistant`, `App\Observers`, `App\Webhooks`, the domain models (`Milestone`, `Todo`, `Task`, `Idea`, `Document`, `Label`, `Comment`, `Template`, …), the domain services, policies, rules and resolvers. The exact list is every unit rated app or mixed below.
* Frontend: `frontend/tests/unit/kit-boundary.test.ts` checks that files under `frontend/layers/*` import nothing of the app (`~/…`, `@/…`, or a relative path out of the layer). The layer `core` exists since Auftrag 154 B, `addressbook` since 135 B; `core` does not know the others.

## Work list: mixed units by step

#### H1 · Detach the manual from the planner (0)

Done (Auftrag 157). Left for K6: the chapters of the base in the kit (H-1) and labels only from the language files of the layer (H-2).

#### H2 · Help anchors into the kit part (1)

* H-4 · Help anchors `data-help` and the event `help:done` in app components (BillingCard, Idea List, CommitList, Kanban) and in core (Version); `agent/LaunchSteps.vue` reads chapters directly (Manual: couplings): mechanism (anchor, event, tips) in the kit, ids and tips per part

#### K4 · Menu as data (shell, palette, zen, registrations) (0)

Done (Auftrag 154 and 155).

#### K5 · Split the schema (0)

Done (Auftrag 156).

The cut through `type User` (Auftrag 126, K3a; made in Auftrag 156):

| Part | Fields |
|---|---|
| core: account | `id`, `name`, `email`, `role`, `activity`, `notifyByEmail`, `avatarUrl`, `createdAt`, `isAgent`, `apiTokens` |
| core: agents (`extend type User` in `core/agents.graphql`) | `agent` |
| identity | `twoFactorConfirmed`, `hasPasskey`, `passkeys`, `approved`, `emailVerified` |
| app (`extend type User` in `account.graphql`) | `projects`, `assignedTasks`, `openProposalsForMe` |

`Query.me`, `Query.users`, `Mutation.updateUser` and `Mutation.deleteUser` only return `User`, so they are core. `MemberCandidate` has no app field; the argument `projectId` of `Query.memberCandidates` stays for the clients.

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
| `Core\Activity\Activity` | core | writes the activity log | `core` package | – | – |
| `Core\Activity\ActivityAction` | core | what happened | `core` package | – | – |
| `Core\Activity\ActivityActor` | core | the account behind an entry, only id and kind | `core` package | – | – |
| `Core\Activity\ActivityChannel` | core | through which entrance | `core` package | – | – |
| `Core\Activity\ActivityContext` | core | who acts, entrance and group of the current request, command or job | `core` package | – | – |
| `Core\Activity\ActivityEntry` | core | one line of the log, append-only | `core` package | – | – |
| `Core\Activity\ActivityEntryBuilder` | core | refuses changes of the log | `core` package | – | – |
| `Core\Activity\ActivityField` | core | how a field may appear | `core` package | – | – |
| `Core\Activity\ActivityObserver` | core | writes the changes of a recordable model | `core` package | – | – |
| `Core\Activity\ActivityOrigin` | core | one state of the context | `core` package | – | – |
| `Core\Activity\ActivityServiceProvider` | core | provider of the activity log | `core` package | – | – |
| `Core\Activity\ActivitySubject` | core | what an entry is about | `core` package | – | – |
| `Core\Activity\ActivityTypes` | core | the kinds the app registers | `core` package | – | – |
| `Core\Activity\ActorKind` | core | person, agent or system | `core` package | – | – |
| `Core\Activity\Http\RecordMcpActivity` | core | marks requests over MCP | `core` package | – | – |
| `Core\Activity\Http\RecordWebActivity` | core | marks requests of the web app | `core` package | – | – |
| `Core\Activity\Recordable` | core | contract of a recorded model | `core` package | – | – |
| `Core\Addressbook\AddressbookRight` | core | the rights of the address book, never for agents | module `addressbook` | – | D (135) |
| `Core\Addressbook\AddressbookServiceProvider` | core | provider of the address book | module `addressbook` | – | D (135) |
| `Core\Addressbook\Contact` | core | a contact: person or organization with a structured address | module `addressbook` | – | D (135) |
| `Core\Addressbook\ContactKind` | core | person or organization | module `addressbook` | – | D (135) |
| `Core\Addressbook\ContactPolicy` | core | who may see and change contacts, asked through gates | module `addressbook` | – | D (135) |
| `Core\Addressbook\GraphQL\ContactInputValidator` | core | address book: resolvers and validation | module `addressbook` | – | D (135) |
| `Core\Addressbook\GraphQL\ContactMutations` | core | address book: resolvers and validation | module `addressbook` | – | D (135) |
| `Core\Addressbook\GraphQL\ContactQueries` | core | address book: resolvers and validation | module `addressbook` | – | D (135) |
| `Core\Addressbook\PostalCode` | core | postal code that fits the country | module `addressbook` | – | D (135) |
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
| `Core\Identity\OAuthUser` | identity | sign-in service (OAuth 2.1, OIDC), already in `App\Core` | `identity` module | – | – |
| `Core\Identity\Oidc\AuthorizationClaims` | identity | sign-in service (OAuth 2.1, OIDC), already in `App\Core` | `identity` module | – | – |
| `Core\Identity\Oidc\IdTokenResponse` | identity | sign-in service (OAuth 2.1, OIDC), already in `App\Core` | `identity` module | – | – |
| `Core\Identity\Oidc\OidcAuthCodeGrant` | identity | sign-in service (OAuth 2.1, OIDC), already in `App\Core` | `identity` module | – | – |
| `Core\Identity\Oidc\OidcKeys` | identity | sign-in service (OAuth 2.1, OIDC), already in `App\Core` | `identity` module | – | – |
| `Core\Identity\Oidc\RotatingRefreshTokenGrant` | identity | sign-in service (OAuth 2.1, OIDC), already in `App\Core` | `identity` module | – | – |
| `Core\Identity\Oidc\UserClaims` | identity | sign-in service (OAuth 2.1, OIDC), already in `App\Core` | `identity` module | – | – |
| `Core\Identity\Policies\OAuthClientPolicy` | identity | sign-in service (OAuth 2.1, OIDC), already in `App\Core` | `identity` module | `Models\User` | K6 |
| `Core\Mcp\McpRegistry` | core | what the app registers with the MCP framework (base package) | `core` package | – | – |
| `Core\Mcp\RegisteredServer` | core | MCP server made of the registration (base package) | `core` package | – | – |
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
| `GraphQL\Errors\OrderRefused` | app | resolver for projects, plans, tasks, documents, ideas, templates | – (stays in the planner) | – | – |
| `GraphQL\Errors\TranslatedRefusalHandler` | core | GraphQL helpers for all resolvers | `core` package | – | K6 |
| `GraphQL\Mutations\AddComment` | app | resolver for projects, plans, tasks, documents, ideas, templates | – (stays in the planner) | – | – |
| `GraphQL\Mutations\AiContextMutations` | app | resolver for projects, plans, tasks, documents, ideas, templates | – (stays in the planner) | – | – |
| `GraphQL\Mutations\ApplyTemplateLabels` | app | resolver for projects, plans, tasks, documents, ideas, templates | – (stays in the planner) | – | – |
| `GraphQL\Mutations\ApproveUser` | identity | approval and 2FA of accounts | `identity` module | `Models\User` | K6 |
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
| `GraphQL\Scalars\LocaleCode` | core | GraphQL helpers for all resolvers | `core` package | – | K6 |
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
| `Listeners\RevokeStrongSessionWithoutFactor` | identity | sign-in and security | `identity` module | `Models\User` | K6 |
| `Listeners\SkipMailForAgents` | core | agent accounts | `core` package | `Models\User` | K6 |
| `Mcp\PlannerInstructions` | app | text of the MCP server of the planner | – (stays in the planner) | – | – |
| `Mcp\PlannerMcp` | app | registers the MCP server of the planner | – (stays in the planner) | – | – |
| `Mcp\ServerInstructions` | core | MCP framework, reads the registration | `core` package | `Models\User` | K6 |
| `Mcp\Servers\MolloPlanerServer` | app | the server of the planner, empty: all of it is registered | – (stays in the planner) | – | – |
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
| `Models\Customer` | app | a contact of the module `addressbook` with its projects: billing (optional module) | billing module (later) | – | – |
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
| `Rules\PlanLocale` | app | rule for domain content | – (stays in the planner) | – | – |
| `Rules\RichTextRule` | app | rule for domain content | – (stays in the planner) | – | – |
| `Rules\SwissIban` | app | billing (optional module) | billing module (later) | – | – |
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
| `Support\PlannerActivity` | app | registers what the planner records in the activity log | – (stays in the planner) | – | – |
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
| `Tools\Schema` | core | JSON Schema of the tool inputs, knows no app | `core` package | – | K6 |
| `Tools\Support\ConfirmsAgentAccess` | core | tool layer for MCP and the assistant | `core` package | `Core\Agents\AgentDirectory`, `Core\Agents\AgentLaunchConfig`, `Models\User` | K6 |
| `Tools\Support\GraphQLFailed` | core | tool layer for MCP and the assistant | `core` package | – | K6 |
| `Tools\Support\GraphQLRunner` | core | tool layer for MCP and the assistant | `core` package | `Models\User` | K6 |
| `Tools\Support\LikeSearch` | core | tool layer for MCP and the assistant | `core` package | – | K6 |
| `Tools\Support\McpCursor` | core | tool layer for MCP and the assistant | `core` package | – | K6 |
| `Tools\Support\McpText` | core | tool layer for MCP and the assistant | `core` package | – | K6 |
| `Tools\Support\ToolArguments` | core | tool layer for MCP and the assistant | `core` package | – | K6 |
| `Tools\Tool` | core | tool layer for MCP and the assistant | `core` package | `Models\User` | K6 |
| `Tools\ToolRegistry` | core | tool layer for MCP and the assistant, reads the registration | `core` package | – | K6 |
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
| `config/addressbook.php` | core | defaults of the address book | module `addressbook` | – | D (135) |
| `config/boost.php` | core | development (Laravel Boost) | `core` package | – | – |
| `config/build.php` | core | build information | `core` package | – | K6 |
| `config/cache.php` | core | Laravel | `core` package | – | – |
| `config/cors.php` | core | Laravel | `core` package | – | – |
| `config/database.php` | core | Laravel | `core` package | – | – |
| `config/filesystems.php` | core | Laravel | `core` package | – | – |
| `config/fortify.php` | identity | Fortify | `identity` module | – | K6 |
| `config/lighthouse.php` | core | GraphQL server (namespaces, middleware) | `core` package | – | K6 |
| `config/local_accounts.php` | core | local accounts | `core` package | – | K6 |
| `config/logging.php` | core | Laravel | `core` package | – | – |
| `config/mail.php` | core | Laravel | `core` package | – | – |
| `config/mcp.php` | core | MCP defaults (redirect domains, schemes) | `core` package | – | K6 |
| `config/permissions.php` | app | standard functions and roles of the planner; places the functions of the base (`Core\Rights\CoreRightsDefaults`) | – (stays in the planner) | – | – |
| `config/queue.php` | core | Laravel | `core` package | – | – |
| `config/sanctum.php` | core | SPA sign-in | `core` package | – | K6 |
| `config/services.php` | mixed | services: mail, Claude API. Split: mail in the kit, Claude API with the assistant | split | – | K6 |
| `config/session.php` | core | Laravel | `core` package | – | – |

### Backend: language files

| Unit | Kind | Reason | Target in the kit | Coupling | Step |
|---|---|---|---|---|---|
| `lang/*/addressbook_rights.php` (de, en) | core | texts of the rights of the address book | module `addressbook` | – | D (135) |
| `lang/*/agents.php` (de, en) | core | agents | `core` package | – | K6 |
| `lang/*/ai_context.php` (de, en) | app | AI context of the project | – (stays in the planner) | – | – |
| `lang/*/assistant.php` (de, en) | app | assistant | – (stays in the planner) | – | – |
| `lang/*/auth.php` (de only) | identity | sign-in | `identity` module | – | K6 |
| `lang/*/addressbook.php` (de, en) | core | texts of the address book | module `addressbook` | – | D (135) |
| `lang/*/billing.php` (de, en) | app | billing (optional module) | – (stays in the planner) | – | – |
| `lang/*/console.php` (de, en) | mixed | texts of all commands, core and app. Split: each command into the file of its part | split | – | K6 |
| `lang/*/core_rights.php` (de, en) | core | texts of the rights of the base | `core` package | – | K6 |
| `lang/*/documents.php` (de, en) | app | documents | – (stays in the planner) | – | – |
| `lang/*/graphql.php` (de, en) | core | error texts of the API; `creator_role_needs_delete` belongs to `SetProjectCreatorRole` and names a project | `core` package | – | K6 |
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
| `enum AgentAccessState` (core/agents.graphql) | core | core type | in `graphql/core` | – | – |
| `type Agent` (core/agents.graphql) | core | core type | in `graphql/core` | – | – |
| `type AgentTemplate` (core/agents.graphql) | core | core type | in `graphql/core` | – | – |
| `type AgentSharedRules` (core/agents.graphql) | core | core type | in `graphql/core` | – | – |
| `type AgentProjectResult` (core/agents.graphql) | core | core type | in `graphql/core` | – | – |
| `type SetAgentProjectsResult` (core/agents.graphql) | core | core type | in `graphql/core` | – | – |
| `type AgentLaunchProject` (core/agents.graphql) | core | core type | in `graphql/core` | – | – |
| `type AgentLaunchEntry` (core/agents.graphql) | core | core type | in `graphql/core` | – | – |
| `type AgentLaunchConfig` (core/agents.graphql) | core | core type | in `graphql/core` | – | – |
| `inputtype CreateAgentInput` (core/agents.graphql) | core | core type | in `graphql/core` | – | – |
| `inputtype UpdateAgentProfileInput` (core/agents.graphql) | core | core type | in `graphql/core` | – | – |
| `inputtype AgentTemplateInput` (core/agents.graphql) | core | core type | in `graphql/core` | – | – |
| `inputtype AgentSharedRulesInput` (core/agents.graphql) | core | core type | in `graphql/core` | – | – |
| `extend type User` (core/agents.graphql) | core | the agent of an account | in `graphql/core` | – | – |
| `extend type User`, `extend type Agent` (account.graphql) | app | projects, tasks and proposals of an account | – (stays in the planner) | – | – |
| `enum ContactKind` (addressbook/addressbook.graphql) | core | address book | module `addressbook` | – | D (135) |
| `type Contact` (addressbook/addressbook.graphql) | core | address book | module `addressbook` | – | D (135) |
| `inputtype ContactInput` (addressbook/addressbook.graphql) | core | address book | module `addressbook` | – | D (135) |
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
| `type PdfLayout` (core/pdf.graphql) | core | core type | in `graphql/core` | – | – |
| `type Letterhead` (core/pdf.graphql) | core | core type | in `graphql/core` | – | – |
| `type PdfFont` (core/pdf.graphql) | core | core type | in `graphql/core` | – | – |
| `type PdfFrame` (core/pdf.graphql) | core | core type | in `graphql/core` | – | – |
| `inputtype PdfLayoutInput` (core/pdf.graphql) | core | core type | in `graphql/core` | – | – |
| `inputtype PdfFrameInput` (core/pdf.graphql) | core | core type | in `graphql/core` | – | – |
| `extend type Project` (billing.graphql) | app | extension in billing.graphql: billing (optional module) | – (stays in the planner) | – | – |
| `extend type Milestone` (billing.graphql) | app | extension in billing.graphql: billing (optional module) | – (stays in the planner) | – | – |
| `scalar LocaleCode` (core/scalars.graphql) | core | core type | in `graphql/core` | – | – |
| `enum ItemStatus` (enums.graphql) | app | domain type | – (stays in the planner) | – | – |
| `enum Right` (core/rights.graphql) | core | core type | in `graphql/core` | – | – |
| `enum RoleScope` (core/rights.graphql) | core | core type | in `graphql/core` | – | – |
| `enum UserActivity` (core/accounts.graphql) | core | core type | in `graphql/core` | – | – |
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
| `type OAuthClient` (identity/identity.graphql) | identity | sign-in service, passkeys | in `graphql/identity` | – | – |
| `type NewOAuthClient` (identity/identity.graphql) | identity | sign-in service, passkeys | in `graphql/identity` | – | – |
| `inputtype CreateUserInput` (core/accounts.graphql) | core | core type | in `graphql/core` | – | – |
| `inputtype UpdateUserInput` (core/accounts.graphql) | core | core type | in `graphql/core` | – | – |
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
| `inputtype LocalizedNameInput` (core/rights.graphql) | core | core type | in `graphql/core` | – | – |
| `inputtype CreateRoleInput` (core/rights.graphql) | core | core type | in `graphql/core` | – | – |
| `inputtype UpdateRoleInput` (core/rights.graphql) | core | core type | in `graphql/core` | – | – |
| `inputtype CreateRoleFunctionInput` (core/rights.graphql) | core | core type | in `graphql/core` | – | – |
| `inputtype UpdateRoleFunctionInput` (core/rights.graphql) | core | core type | in `graphql/core` | – | – |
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
| `scalar Date` (core/scalars.graphql) | core | core type | in `graphql/core` | – | – |
| `scalar DateTime` (core/scalars.graphql) | core | core type | in `graphql/core` | – | – |
| `scalar RichText` (scalars.graphql) | app | domain type | – (stays in the planner) | – | – |
| `scalar Upload` (core/scalars.graphql) | core | core type | in `graphql/core` | – | – |
| `type User` (core/accounts.graphql) | core | core type | in `graphql/core` | – | – |
| `type Passkey` (identity/identity.graphql) | identity | sign-in service, passkeys | in `graphql/identity` | – | – |
| `type ApiToken` (core/accounts.graphql) | core | core type | in `graphql/core` | – | – |
| `type NewApiToken` (core/accounts.graphql) | core | core type | in `graphql/core` | – | – |
| `type Project` (types.graphql) | app | domain type | – (stays in the planner) | – | – |
| `type ProjectMember` (types.graphql) | app | domain type | – (stays in the planner) | – | – |
| `type MemberCandidate` (core/accounts.graphql) | core | core type | in `graphql/core` | – | – |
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
| `type AppSettings` (core/settings.graphql) | core | core type | in `graphql/core` | – | – |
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
| `type PermissionMatrix` (core/rights.graphql) | core | core type | in `graphql/core` | – | – |
| `type SystemRightRow` (core/rights.graphql) | core | core type | in `graphql/core` | – | – |
| `type ProjectRightRow` (core/rights.graphql) | core | core type | in `graphql/core` | – | – |
| `type Role` (core/rights.graphql) | core | core type | in `graphql/core` | – | – |
| `type RoleFunction` (core/rights.graphql) | core | core type | in `graphql/core` | – | – |
| `type LocalizedName` (core/rights.graphql) | core | core type | in `graphql/core` | – | – |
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
| `Query.agents` (core/agents.graphql) | core | Resolver `Core\Agents\GraphQL\AgentQueries` | `core` package | – | – |
| `Query.agent` (core/agents.graphql) | core | Resolver `Core\Agents\GraphQL\AgentQueries` | `core` package | – | – |
| `Query.agentTemplates` (core/agents.graphql) | core | Resolver `Core\Agents\GraphQL\AgentQueries` | `core` package | – | – |
| `Query.agentTemplate` (core/agents.graphql) | core | Resolver `Core\Agents\GraphQL\AgentQueries` | `core` package | – | – |
| `Query.agentSharedRules` (core/agents.graphql) | core | Resolver `Core\Agents\GraphQL\AgentQueries` | `core` package | – | – |
| `Query.agentModels` (core/agents.graphql) | core | Resolver `Core\Agents\GraphQL\AgentQueries` | `core` package | – | – |
| `Query.agentLaunchConfig` (core/agents.graphql) | core | Resolver `Core\Agents\GraphQL\AgentQueries` | `core` package | – | – |
| `Mutation.createAgent` (core/agents.graphql) | core | Resolver `Core\Agents\GraphQL\AgentMutations` | `core` package | – | – |
| `Mutation.updateAgentProfile` (core/agents.graphql) | core | Resolver `Core\Agents\GraphQL\AgentMutations` | `core` package | – | – |
| `Mutation.setAgentProjects` (core/agents.graphql) | core | Resolver `Core\Agents\GraphQL\AgentMutations` | `core` package | – | – |
| `Mutation.deactivateAgent` (core/agents.graphql) | core | Resolver `Core\Agents\GraphQL\AgentMutations` | `core` package | – | – |
| `Mutation.reactivateAgent` (core/agents.graphql) | core | Resolver `Core\Agents\GraphQL\AgentMutations` | `core` package | – | – |
| `Mutation.upsertAgentTemplate` (core/agents.graphql) | core | Resolver `Core\Agents\GraphQL\AgentMutations` | `core` package | – | – |
| `Mutation.deleteAgentTemplate` (core/agents.graphql) | core | Resolver `Core\Agents\GraphQL\AgentMutations` | `core` package | – | – |
| `Mutation.resetAgentTemplate` (core/agents.graphql) | core | Resolver `Core\Agents\GraphQL\AgentMutations` | `core` package | – | – |
| `Mutation.updateAgentSharedRules` (core/agents.graphql) | core | Resolver `Core\Agents\GraphQL\AgentMutations` | `core` package | – | – |
| `Query.contacts` (addressbook/addressbook.graphql) | core | address book | module `addressbook` | – | D (135) |
| `Query.contact` (addressbook/addressbook.graphql) | core | address book | module `addressbook` | – | D (135) |
| `Mutation.createContact` (addressbook/addressbook.graphql) | core | address book | module `addressbook` | – | D (135) |
| `Mutation.updateContact` (addressbook/addressbook.graphql) | core | address book | module `addressbook` | – | D (135) |
| `Mutation.archiveContact` (addressbook/addressbook.graphql) | core | address book | module `addressbook` | – | D (135) |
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
| `Query.oauthClients` (identity/identity.graphql) | identity | Resolver `Core\Identity\GraphQL\OAuthClients` | `identity` module | – | – |
| `Mutation.createOAuthClient` (identity/identity.graphql) | identity | Resolver `Core\Identity\GraphQL\CreateOAuthClient` | `identity` module | – | – |
| `Mutation.revokeOAuthClient` (identity/identity.graphql) | identity | Resolver `Core\Identity\GraphQL\RevokeOAuthClient` | `identity` module | – | – |
| `Mutation.createUser` (core/accounts.graphql) | core | Resolver `GraphQL\Mutations\CreateUser` | `core` package | – | K6 |
| `Mutation.updateUser` (core/accounts.graphql) | core | returns `User` | `core` package | – | K6 |
| `Mutation.resetUserTwoFactor` (identity/identity.graphql) | identity | Resolver `GraphQL\Mutations\ResetUserTwoFactor` | `identity` module | – | K6 |
| `Mutation.approveUser` (identity/identity.graphql) | identity | Resolver `GraphQL\Mutations\ApproveUser` | `identity` module | – | K6 |
| `Mutation.rejectUser` (identity/identity.graphql) | identity | Resolver `GraphQL\Mutations\RejectUser` | `identity` module | – | K6 |
| `Mutation.deleteUser` (core/accounts.graphql) | core | returns `User` | `core` package | – | K6 |
| `Mutation.updateMyNotifications` (core/accounts.graphql) | core | Resolver `GraphQL\Mutations\UpdateMyNotifications` | `core` package | – | K6 |
| `Mutation.updateMyAvatar` (core/accounts.graphql) | core | Resolver `GraphQL\Mutations\UpdateMyAvatar` | `core` package | – | K6 |
| `Mutation.deleteUserAvatar` (core/accounts.graphql) | core | Resolver `GraphQL\Mutations\DeleteUserAvatar` | `core` package | – | K6 |
| `Mutation.createApiToken` (core/accounts.graphql) | core | Resolver `GraphQL\Mutations\CreateApiToken` | `core` package | – | K6 |
| `Mutation.deleteApiToken` (core/accounts.graphql) | core | Resolver `GraphQL\Mutations\DeleteApiToken` | `core` package | – | K6 |
| `Mutation.createAgentToken` (core/accounts.graphql) | core | Resolver `GraphQL\Mutations\CreateAgentToken` | `core` package | – | K6 |
| `Mutation.revokeAgentToken` (core/accounts.graphql) | core | Resolver `GraphQL\Mutations\RevokeAgentToken` | `core` package | – | K6 |
| `Mutation.updateAppSettings` (core/settings.graphql) | core | Resolver `GraphQL\Mutations\UpdateAppSettings` | `core` package | – | K6 |
| `Mutation.setProjectCreatorRole` (core/settings.graphql) | core | Resolver `GraphQL\Mutations\SetProjectCreatorRole` | `core` package | – | K6 |
| `Mutation.createRole` (core/rights.graphql) | core | Resolver `GraphQL\Mutations\ManageRoles` | `core` package | – | K6 |
| `Mutation.updateRole` (core/rights.graphql) | core | Resolver `GraphQL\Mutations\ManageRoles` | `core` package | – | K6 |
| `Mutation.duplicateRole` (core/rights.graphql) | core | Resolver `GraphQL\Mutations\ManageRoles` | `core` package | – | K6 |
| `Mutation.deleteRole` (core/rights.graphql) | core | Resolver `GraphQL\Mutations\ManageRoles` | `core` package | – | K6 |
| `Mutation.setDefaultRole` (core/rights.graphql) | core | Resolver `GraphQL\Mutations\ManageRoles` | `core` package | – | K6 |
| `Mutation.resetRole` (core/rights.graphql) | core | Resolver `GraphQL\Mutations\ManageRoles` | `core` package | – | K6 |
| `Mutation.createRoleFunction` (core/rights.graphql) | core | Resolver `GraphQL\Mutations\ManageRoleFunctions` | `core` package | – | K6 |
| `Mutation.updateRoleFunction` (core/rights.graphql) | core | Resolver `GraphQL\Mutations\ManageRoleFunctions` | `core` package | – | K6 |
| `Mutation.duplicateRoleFunction` (core/rights.graphql) | core | Resolver `GraphQL\Mutations\ManageRoleFunctions` | `core` package | – | K6 |
| `Mutation.deleteRoleFunction` (core/rights.graphql) | core | Resolver `GraphQL\Mutations\ManageRoleFunctions` | `core` package | – | K6 |
| `Mutation.resetRoleFunction` (core/rights.graphql) | core | Resolver `GraphQL\Mutations\ManageRoleFunctions` | `core` package | – | K6 |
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
| `Query.me` (core/accounts.graphql) | core | returns `User` | `core` package | – | K6 |
| `Query.users` (core/accounts.graphql) | core | returns `User` | `core` package | – | K6 |
| `Query.memberCandidates` (core/accounts.graphql) | core | Resolver `GraphQL\Queries\MemberCandidates` | `core` package | – | K6 |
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
| `Query.viewerRights` (core/rights.graphql) | core | Resolver `GraphQL\Queries\ViewerRights` | `core` package | – | K6 |
| `Query.roles` (core/rights.graphql) | core | Resolver `GraphQL\Queries\Roles` | `core` package | – | K6 |
| `Query.rights` (core/rights.graphql) | core | Resolver `GraphQL\Queries\RightsOfScope` | `core` package | – | K6 |
| `Query.roleFunctions` (core/rights.graphql) | core | Resolver `GraphQL\Queries\RoleFunctions` | `core` package | – | K6 |
| `Query.permissionMatrix` (core/rights.graphql) | core | Resolver `GraphQL\Queries\PermissionMatrixQuery` | `core` package | – | K6 |
| `Query.ideas` (queries.graphql) | app | returns `Idea` | – (stays in the planner) | – | – |
| `Query.idea` (queries.graphql) | app | Resolver `GraphQL\Queries\IdeaQuery` | – (stays in the planner) | – | – |
| `Query.ideaFilterOptions` (queries.graphql) | app | Resolver `GraphQL\Queries\IdeaFilterOptions` | – (stays in the planner) | – | – |
| `Query.appSettings` (core/settings.graphql) | core | Resolver `GraphQL\Queries\AppSettings` | `core` package | – | K6 |
| `Query.trash` (queries.graphql) | mixed | Resolver `GraphQL\Queries\Trash`. Split: trash in core with registered kinds (project, task, document …) | split | – | K6 |
| `Query.documents` (queries.graphql) | app | Resolver `GraphQL\Queries\DocumentQueries` | – (stays in the planner) | – | – |
| `Query.document` (queries.graphql) | app | Resolver `GraphQL\Queries\DocumentQueries` | – (stays in the planner) | – | – |
| `Query.documentVersion` (queries.graphql) | app | Resolver `GraphQL\Queries\DocumentQueries` | – (stays in the planner) | – | – |

### Frontend: pages

| Unit | Kind | Reason | Target in the kit | Coupling | Step |
|---|---|---|---|---|---|
| `pages/account-pending.vue` | identity | sign-in, registration, setup | layers/identity | – | K6 |
| `pages/admin/agents/[id].vue` | core | administration: accounts, agents, roles, settings | layers/core | `components/agent/ProjectsSection.vue`, `utils/share.ts` | K6 |
| `pages/admin/agents/index.vue` | core | administration: accounts, agents, roles, settings | layers/core | `components/rich-text/Editor.vue` | K6 |
| `pages/admin/agents/templates/[id].vue` | core | administration: accounts, agents, roles, settings | layers/core | – | K6 |
| `pages/admin/oauth-clients.vue` | identity | clients of the sign-in service | layers/identity | – | K6 |
| `pages/admin/roles.vue` | core | administration: accounts, agents, roles, settings | layers/core | – | K6 |
| `pages/admin/settings.vue` | core | administration: accounts, agents, roles, settings | layers/core | – | K6 |
| `pages/admin/users.vue` | core | administration: accounts, agents, roles, settings | layers/core | – | K6 |
| `pages/assistant.vue` | app | page of the planner | – (stays in the planner) | – | – |
| `pages/billing/billable.vue` | app | billing (optional module) | billing module (later) | – | – |
| `pages/billing/customers/[id].vue` | app | billing (optional module) | billing module (later) | – | – |
| `pages/billing/customers/index.vue` | app | billing (optional module) | billing module (later) | – | – |
| `pages/billing/index.vue` | app | billing (optional module) | billing module (later) | – | – |
| `pages/billing/invoices/[id].vue` | app | billing (optional module) | billing module (later) | – | – |
| `pages/billing/invoices/index.vue` | app | billing (optional module) | billing module (later) | – | – |
| `pages/billing/settings.vue` | app | billing (optional module) | billing module (later) | – | – |
| `pages/forgot-password.vue` | identity | sign-in, registration, setup | layers/identity | – | K6 |
| `pages/help/[id].vue` | core | help: flow; chapters and areas come from the build | layers/core | `components/help/ChapterNav.vue`, `components/help/Toc.vue`, `components/rich-text/View.vue`, `utils/manual.ts`, `utils/share.ts` | K6 |
| `pages/help/index.vue` | core | help: flow; chapters and areas come from the build | layers/core | `utils/manual.ts` | K6 |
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
| `components/AppShell.vue` | core | the shell: draws the registered menus, slots for the app | in `layers/core` | – | – |
| `components/ColorModeSelect.vue` | core | UI building block | layers/core | – | K6 |
| `components/ColorModeSwitch.vue` | core | UI building block | layers/core | – | K6 |
| `components/ConfirmModal.vue` | core | UI building block | layers/core | – | K6 |
| `components/DueDate.vue` | app | building block of the planner | – (stays in the planner) | – | – |
| `components/EmptyState.vue` | core | UI building block | layers/core | – | K6 |
| `components/ItemIcon.vue` | core | UI building block | in `layers/core` | – | – |
| `components/LabelPicker.vue` | app | building block of the planner | – (stays in the planner) | – | – |
| `components/LoadingState.vue` | core | UI building block | layers/core | – | K6 |
| `components/LocaleSwitch.vue` | core | UI building block | layers/core | – | K6 |
| `components/MilestoneNumber.vue` | app | building block of the planner | – (stays in the planner) | – | – |
| `components/MenuNavigation.vue` | core | the sections of the sidebar | in `layers/core` | – | – |
| `components/NavList.vue` | core | UI building block | in `layers/core` | – | – |
| `components/PageFrame.vue` | core | UI building block | layers/core | – | K6 |
| `components/PasswordConfirmField.vue` | core | UI building block | layers/core | – | K6 |
| `components/PasswordPromptModal.vue` | core | UI building block | layers/core | – | K6 |
| `components/ProjectFilter.vue` | app | building block of the planner | – (stays in the planner) | – | – |
| `components/ProjectTabs.vue` | app | building block of the planner | – (stays in the planner) | – | – |
| `components/StatusBadge.vue` | app | building block of the planner | – (stays in the planner) | – | – |
| `components/StepTimeline.vue` | core | UI building block | layers/core | – | K6 |
| `components/TabLabel.vue` | core | UI building block | layers/core | – | K6 |
| `components/TaskLabels.vue` | app | building block of the planner | – (stays in the planner) | – | – |
| `components/UserAvatar.vue` | core | UI building block | layers/core | – | K6 |
| `components/UserAvatarGroup.vue` | core | UI building block | layers/core | – | K6 |
| `components/UserLine.vue` | core | UI building block | layers/core | – | K6 |
| `components/VersionBadge.vue` | core | UI building block | layers/core | – | K6 |
| `components/addressbook/ContactCard.vue` | core | address book: address and how to reach the contact | in `layers/addressbook` | – | D (135) |
| `components/addressbook/ContactFormModal.vue` | core | address book: create and change | in `layers/addressbook` | `components/AppDialog.vue`, `components/form/*`, `composables/useGraphqlForm.ts` (by name) | D (135) |
| `components/addressbook/ContactList.vue` | core | address book: list with search and archive | in `layers/addressbook` | `components/ActionMenu.vue`, `components/EmptyState.vue`, `components/LoadingState.vue` (by name) | D (135) |
| `components/addressbook/ContactSelect.vue` | core | address book: choice of a contact | in `layers/addressbook` | – | D (135) |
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
| `components/billing/CustomerFormModal.vue` | app | the form of the address book with the words of the billing | billing module (later) | – | – |
| `components/billing/InvoiceStatusBadge.vue` | app | billing (optional module) | billing module (later) | – | – |
| `components/billing/LetterheadCard.vue` | core | letterhead, sender (PDF frame) | layers/core | `composables/useBillingPdf.ts`, `graphql/billing.ts` | K6 |
| `components/billing/SenderCard.vue` | core | letterhead, sender (PDF frame) | layers/core | `graphql/billing.ts` | K6 |
| `components/command/CommandPalette.vue` | core | command palette: draws the registered commands | in `layers/core` | – | – |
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
| `components/help/ChapterNav.vue` | core | help: flow; chapters and areas come from the build | layers/core | `components/help/Toc.vue`, `utils/manual.ts` | K6 |
| `components/help/Toc.vue` | core | help: flow; chapters and areas come from the build | layers/core | `utils/manual.ts` | K6 |
| `components/icon/Picker.vue` | core | icon picker | layers/core | – | K6 |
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
| `components/trash/List.vue` | mixed | trash list. Split: list with registered kinds | split | `utils/trash.ts` | K6 |
| `components/zen/MoodDrawer.vue` | core | zen view: brightness and contrast | in `layers/core` | – | – |
| `components/zen/ZenShell.vue` | core | zen view: the frame, the app gives the title | in `layers/core` | – | – |

### Frontend: composables

| Unit | Kind | Reason | Target in the kit | Coupling | Step |
|---|---|---|---|---|---|
| `composables/useAccountFlow.ts` | identity | sign-in and security | layers/identity | – | K6 |
| `composables/useApiBase.ts` | core | general helper | layers/core | – | K6 |
| `composables/useAssigneeChoice.ts` | app | helper of the planner | – (stays in the planner) | – | – |
| `composables/useBillingPdf.ts` | app | helper of the planner | – (stays in the planner) | – | – |
| `composables/useBuildInfo.ts` | core | general helper | layers/core | – | K6 |
| `composables/useColorScheme.ts` | core | general helper | layers/core | – | K6 |
| `composables/useCommands.ts` | core | registration of the commands | in `layers/core` | – | – |
| `composables/useConfirmedDelete.ts` | core | general helper | layers/core | – | K6 |
| `composables/useContacts.ts` | core | address book: read | in `layers/addressbook` | – | D (135) |
| `composables/useContactStore.ts` | core | address book: write, events of the help | in `layers/addressbook` | – | D (135) |
| `composables/useDebouncedRef.ts` | core | general helper | layers/core | – | K6 |
| `composables/useDelete.ts` | core | general helper | layers/core | `composables/useTrashRestore.ts` | K6 |
| `composables/useDocumentExport.ts` | app | helper of the planner | – (stays in the planner) | – | – |
| `composables/useGraphqlForm.ts` | core | general helper | layers/core | – | K6 |
| `composables/useLocalDraft.ts` | core | general helper | layers/core | – | K6 |
| `composables/useMenu.ts` | core | registration of the menus | in `layers/core` | – | – |
| `composables/useMemberChoice.ts` | core | general helper | layers/core | – | K6 |
| `composables/useOpenMilestones.ts` | app | helper of the planner | – (stays in the planner) | – | – |
| `composables/usePasswordPrompt.ts` | core | general helper | layers/core | – | K6 |
| `composables/usePasswordStep.ts` | identity | sign-in and security | layers/identity | – | K6 |
| `composables/useProject.ts` | app | helper of the planner | – (stays in the planner) | – | – |
| `composables/useProjectCreate.ts` | app | helper of the planner | – (stays in the planner) | – | – |
| `composables/useReferenceCommands.ts` | app | search by reference in the palette | – (stays in the planner) | – | – |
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
| `composables/useViewMode.ts` | core | the view (full, calm, focus), registered focus targets | in `layers/core` | – | – |
| `composables/useViewShortcuts.ts` | core | keys of the views | in `layers/core` | – | – |
| `composables/useViewer.ts` | core | general helper | layers/core | `utils/assistant-storage.ts` | K6 |
| `composables/useVisibleOnce.ts` | core | general helper | layers/core | – | K6 |
| `composables/useZen.ts` | core | starting zen, registered content areas | in `layers/core` | – | – |
| `composables/useZenTitle.ts` | app | title of the zen frame: the project | – (stays in the planner) | – | – |
| `composables/useZenMood.ts` | core | the mood of the zen view | in `layers/core` | – | – |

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
| `utils/commands.ts` (layer) | core | commands: types, rights, filter | in `layers/core` | – | – |
| `utils/commands.ts` | app | entries of the planner: pages, projects, sign out | – (stays in the planner) | – | – |
| `utils/contact.ts` | core | address book: types, name and lines of the address | in `layers/addressbook` | – | D (135) |
| `utils/dates.ts` | core | general helper | layers/core | – | K6 |
| `utils/db-schema.ts` | core | general helper | layers/core | – | K6 |
| `utils/device-name.ts` | core | general helper | layers/core | – | K6 |
| `utils/document-diff.ts` | app | helper of the planner | – (stays in the planner) | – | – |
| `utils/focus.ts` | core | general helper | layers/core | – | K6 |
| `utils/icon-name.ts` | core | general helper | in `layers/core` | – | – |
| `utils/icon-search.ts` | core | general helper | layers/core | – | K6 |
| `utils/kanban.ts` | app | helper of the planner | – (stays in the planner) | – | – |
| `utils/labels.ts` | app | helper of the planner | – (stays in the planner) | – | – |
| `utils/letterhead-guide.ts` | core | general helper | layers/core | – | K6 |
| `utils/manual.ts` | core | loader of the help; the data is made by the build from the chapters of the app | layers/core | – | K6 |
| `utils/menu.ts` | core | the menu as data: types, order, rights | in `layers/core` | – | – |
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
| `utils/shortcuts.ts` | core | general helper | in `layers/core` | – | – |
| `utils/steingarten.ts` | core | general helper | in `layers/core` | – | – |
| `utils/text-search.ts` | core | general helper | in `layers/core` | – | – |
| `utils/trash.ts` | app | helper of the planner | – (stays in the planner) | – | – |
| `utils/versions.ts` | core | general helper | layers/core | – | K6 |
| `utils/skip-link.ts` | core | general helper | in `layers/core` | – | – |
| `utils/wa-icons.ts` | core | general helper | layers/core | – | K6 |
| `utils/zen-area.ts` | app | content areas of the planner | – (stays in the planner) | – | – |
| `utils/zen-areas.ts` | core | content areas: rules without an app | in `layers/core` | – | – |

### Frontend: queries (graphql/*.ts)

| Unit | Kind | Reason | Target in the kit | Coupling | Step |
|---|---|---|---|---|---|
| `graphql/admin.ts` | core | core queries | layers/core | – | K6 |
| `graphql/agents.ts` | core | core queries | layers/core | – | K6 |
| `graphql/aicontext.ts` | app | queries of the planner | – (stays in the planner) | – | – |
| `graphql/assistant.ts` | app | queries of the planner | – (stays in the planner) | – | – |
| `graphql/billing.ts` | app | queries of the planner | – (stays in the planner) | – | – |
| `graphql/contacts.ts` | core | address book: queries | in `layers/addressbook` | – | D (135) |
| `graphql/dashboard.ts` | app | queries of the planner | – (stays in the planner) | – | – |
| `graphql/documents.ts` | app | queries of the planner | – (stays in the planner) | – | – |
| `graphql/ideas.ts` | app | queries of the planner | – (stays in the planner) | – | – |
| `graphql/labels.ts` | app | queries of the planner | – (stays in the planner) | – | – |
| `graphql/planer.ts` | app | queries of the planner | – (stays in the planner) | – | – |
| `graphql/profile.ts` | core | core queries | layers/core | – | K6 |
| `graphql/project.ts` | app | queries of the planner | – (stays in the planner) | – | – |
| `graphql/projects.ts` | app | queries of the planner | – (stays in the planner) | – | – |
| `graphql/rights.ts` | core | core queries | layers/core | – | K6 |
| `graphql/roles.ts` | core | core queries | layers/core | – | K6 |
| `graphql/security.ts` | core | core queries | layers/core | – | K6 |
| `graphql/settings.ts` | core | core queries | layers/core | – | K6 |
| `graphql/statistics.ts` | app | queries of the planner | – (stays in the planner) | – | – |
| `graphql/task.ts` | app | queries of the planner | – (stays in the planner) | – | – |
| `graphql/trash.ts` | app | queries of the planner | – (stays in the planner) | – | – |
| `graphql/viewer.ts` | core | core queries | layers/core | – | K6 |
| `graphql/zen.ts` | app | queries of the planner | – (stays in the planner) | – | – |

### Frontend: layouts, plugins, middleware, CSS

| Unit | Kind | Reason | Target in the kit | Coupling | Step |
|---|---|---|---|---|---|
| `app.vue` | core | root of the app | layers/core | – | K6 |
| `assets/css/animations.css` | core | base style, theme | layers/core | – | K6 |
| `assets/css/base.css` | core | base style, theme | layers/core | – | K6 |
| `assets/css/rich-text.css` | app | style of the planner (RichText) | – (stays in the planner) | – | – |
| `assets/css/webawesome.css` | core | base style, theme | layers/core | – | K6 |
| `assets/css/zen.css` | core | zen style | in `layers/core` | – | – |
| `assets/css/zen-planner.css` | app | zen style of task, status and board | – (stays in the planner) | – | – |
| `error.vue` | core | root of the app | layers/core | – | K6 |
| `layouts/auth.vue` | identity | frame of the sign-in pages | layers/identity | – | K6 |
| `layouts/default.vue` | app | fills the slots of the shell: search, zen, logo, version, dialogs | – (stays in the planner) | – | – |
| `middleware/auth.global.ts` | core | sign-in and rights per route | layers/core | – | K6 |
| `middleware/rights.global.ts` | core | sign-in and rights per route | layers/core | – | K6 |
| `plugins/api-errors.ts` | core | API, errors, Web Awesome | layers/core | – | K6 |
| `plugins/api.ts` | core | API, errors, Web Awesome | layers/core | `utils/trash.ts` | K6 |
| `plugins/menu.ts` | app | registers the menus of the planner | – (stays in the planner) | – | – |
| `plugins/view-mode.ts` | core | the view on `<html>` | in `layers/core` | – | – |
| `plugins/webawesome.client.ts` | core | API, errors, Web Awesome | layers/core | – | K6 |
| `plugins/zen-colors.ts` | core | zen colours on `<html>` | in `layers/core` | – | – |
| `plugins/commands.ts` | app | registers the commands of the planner | – (stays in the planner) | – | – |
| `plugins/zen.ts` | app | registers the content areas of the planner | – (stays in the planner) | – | – |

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
| `addressbook.*` (28) | core | text of the address book | in `layers/addressbook` | – | D (135) |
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
| `zen.*` (27) | core | zen view | layers/core | – | K6 |
| `command.*` (8) | core | command palette (`group.project`, `notFound`, `inTrash`, `archived` are the planner’s) | layers/core | – | K6 |
| `documents.*` (92) | app | text of the planner | – (stays in the planner) | – | – |
| `oauth.*` (16) | identity | sign-in, security | layers/identity | – | K6 |
| `help.*` (40) | mixed | help. Split: flow in the kit, chapter texts of the app | split | – | K6 |
| `billing.*` (166) | app | billing (optional module) | – (stays in the planner) | – | – |
| `build.*` (7) | core | core text | layers/core | – | K6 |

### Manual: couplings

| Unit | Kind | Reason | Target in the kit | Coupling | Step |
|---|---|---|---|---|---|
| H-1 · One source for all chapters: `handbuch/de`, `handbuch/en` (header `scope: core` or `app`), built by `frontend/scripts/manual.mjs` into `app/data/manual/*.json` and `public/manual/` | mixed | the build is in the kit part (`frontend/scripts/manual/`), the chapters of both are still in one folder. Split: core chapters neutral with `{{app:name}}` (H4), app chapters in its repo; the script reads both sources | split | – | K6 |
| H-2 · `manual.mjs` reads the labels from `frontend/i18n/locales/<lang>.json` | mixed | one language file for core and app: a kit chapter depends on keys of the planner. Split: kit chapters only with keys of `layers/core`; after the language files are split (K6) | split | – | K6 |
| H-3 · Chapters name pages, rights (`Right`), MCP tools and commands; `pages/help/[id].vue` resolves them with `rightEnum` and shows the text with `RichTextView` | core | the rights come from the registration; the text view (`RichTextView`) is still in the app | layers/core | `components/RichTextView.vue` | K6 |
| H-4 · Help anchors `data-help` and the event `help:done` in app components (BillingCard, Idea List, CommitList, Kanban) and in core (Version); `agent/LaunchSteps.vue` reads chapters directly | mixed | anchors are a core pattern, the ids belong to each part. Split: mechanism (anchor, event, tips) in the kit, ids and tips per part | split | – | H2 |

### Zen and command palette

| Unit | Kind | Reason | Target in the kit | Coupling | Step |
|---|---|---|---|---|---|
| Zen view: `components/zen/ZenShell.vue`, `MoodDrawer.vue`, `composables/useZen.ts`, `useZenMood.ts`, `useViewMode.ts`, `utils/zen-areas.ts`, `steingarten.ts`, `plugins/zen-colors.ts`, `view-mode.ts`, `assets/css/zen.css`, keys `zen.*` | core | frame, mood, colours and rules; the areas, the title and the names of the focus targets come from the app | in `layers/core` | – | – |
| Command palette: `components/command/CommandPalette.vue`, `composables/useCommands.ts`, `useViewShortcuts.ts`, `utils/commands.ts`, `utils/shortcuts.ts`, keys `command.*` | core | palette, search field and shortcuts; the commands are registered by the app | in `layers/core` | – | – |
