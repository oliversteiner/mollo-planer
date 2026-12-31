/**
 * The functions of the app that the help can explain (Auftrag 94, hilfe.md §2): one id per action, `area.action`, English,
 * never translated and never renamed. The same id is at the main element (`data-help`), in the event that the action is done
 * (`helpDone`) and in the manual (`functions` in the head of a chapter). A test keeps the three together.
 *
 * The ids in camelCase and `ideas-project-filter` are older than the rule and stay, because an id is never renamed.
 */
export const HELP_FUNCTIONS = {
  'auth.sign-in': 'Sign in with password or passkey',
  'zen.start': 'Start the Zen view',
  'search.open-ref': 'Open something by its reference in the command palette',

  'project.create': 'Create a project',
  'project.add-member': 'Add a member to a project',
  'project-settings.repository': 'Enter the repository of a project',
  'project-settings.show-prices': 'Show or hide the prices of a project',
  'plan.export': 'Download the plan of a project as a file',
  'plan.import': 'Import a plan from a file',
  'template.create': 'Create a project template',

  'milestone.create': 'Create a milestone',
  'todo.create': 'Create a ToDo',
  'task.create': 'Create a task',
  'task.edit': 'Edit a task',
  'task.move': 'Move a task on the board, to another status or place',
  'task.commit-add': 'Add a commit to a task',
  'comment.add': 'Comment on a task',
  'trash.restore': 'Restore something from the trash',

  'kanban.scope': 'Choose the milestones the board shows',
  'kanban.person': 'Filter the board by person',
  'kanban.view': 'Choose how the board is shown',
  'kanban.group': 'Collapse or expand a group of the board',
  'kanban.column': 'Collapse or expand a column of the board',
  'kanban.more': 'Load more tasks of a column',

  'document.create': 'Create a document',
  'document.export': 'Export a document as Markdown or PDF',

  'idea.create': 'Note down an idea',
  'idea.adopt': 'Adopt the proposal of an agent',
  'idea.adoptLabels': 'Choose the labels when adopting a proposal',
  'idea.adjust': 'Adjust a proposal in the assistant',
  'idea.discard': 'Discard a proposal or an idea',
  'ideas-project-filter': 'Filter the ideas by project',

  'agent.create': 'Create an agent',
  'agent.edit-persona': 'Change the instructions of an agent',
  'agent.edit-rules': 'Change the rules for all agents',
  'agent.set-projects': 'Choose the projects of an agent',
  'agent.create-token': 'Create an access for an agent',
  'agent.storeToken': 'Store the access of an agent in the keychain',
  'agent.start': 'Set up and start an agent on the own computer',
  'agent.deactivate': 'Deactivate an agent',

  'user.create': 'Create or invite a person',
  'role.create': 'Create a role',
  'system.copyBuild': 'Copy the build identifier',

  'customer.create': 'Create a customer',
  'invoice.create': 'Create the draft of an invoice',
  'invoice.issue': 'Issue an invoice'
} as const satisfies Record<string, string>

export type HelpFunction = keyof typeof HELP_FUNCTIONS

/**
 * Actions that are done when the server has answered a mutation: name of the operation → function. One place for every way
 * there (form, menu, dragging, command palette); the link in plugins/api.ts reports them. An action that is no mutation of
 * its own, or only sometimes the function, calls `helpDone` itself.
 */
export const HELP_MUTATIONS: Readonly<Record<string, HelpFunction>> = {
  CreateProject: 'project.create',
  CreateTemplate: 'template.create',
  CreateTemplateFromFile: 'template.create',
  CreateTemplateFromProject: 'template.create',
  CreateMilestone: 'milestone.create',
  CreateTodo: 'todo.create',
  CreateTask: 'task.create',
  UpdateTask: 'task.edit',
  MoveTask: 'task.move',
  AddTaskCommit: 'task.commit-add',
  AddComment: 'comment.add',
  RestoreFromTrash: 'trash.restore',
  CreateDocument: 'document.create',
  ExportDocumentPdf: 'document.export',
  CreateIdea: 'idea.create',
  AdoptIdea: 'idea.adopt',
  DiscardIdea: 'idea.discard',
  CreateAgent: 'agent.create',
  CreateAgentFull: 'agent.create',
  UpdateAgentProfile: 'agent.edit-persona',
  UpdateAgentSharedRules: 'agent.edit-rules',
  SetAgentProjects: 'agent.set-projects',
  CreateAgentToken: 'agent.create-token',
  DeactivateAgent: 'agent.deactivate',
  CreateUser: 'user.create',
  CreateRole: 'role.create',
  CreateCustomer: 'customer.create',
  CreateInvoiceDraft: 'invoice.create',
  IssueInvoice: 'invoice.issue'
}

/** The function that the answer of an operation completes, or null: a failure, a dry run and a refused plan complete nothing. */
export function functionDoneBy(operation: string | undefined, variables: Record<string, unknown>, result: { data?: unknown, errors?: readonly unknown[] | null }): HelpFunction | null {
  if (!result.data || (result.errors?.length ?? 0) > 0 || variables.dryRun === true) {
    return null
  }

  const answers = Object.values(result.data) as ({ ok?: boolean, results?: { ok: boolean }[] } | null)[]

  // Refused as a whole, or (projects of an agent) each part of it.
  if (answers.some(answer => answer?.ok === false || (answer?.results?.length && answer.results.every(part => !part.ok)))) {
    return null
  }

  // The assistant writes with the same mutation: for a proposal it is adjusting it, else adding to the plan by talking.
  if (operation === 'ImportPlan') {
    return variables.ideaId ? 'idea.adjust' : variables.appendOnly ? null : 'plan.import'
  }

  // The form sends the title; the note «done without a commit» uses the same mutation and is no editing.
  if (operation === 'UpdateTask' && (variables.input as { title?: unknown } | undefined)?.title === undefined) {
    return null
  }

  return HELP_MUTATIONS[operation ?? ''] ?? null
}
