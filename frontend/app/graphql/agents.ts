import { graphql } from '~/graphql/generated'

/**
 * The page «Agenten» (Auftrag 78, docs/ux-agenten.md): agents with persona, templates, shared rules. Everything needs
 * the system right agents.manage; the backend checks it again.
 */

/** The list: what a row shows (6.2). No instructions: they are only loaded on the page of one agent. */
export const agentsQuery = graphql(`
  query Agents {
    agents {
      id
      name
      identifier
      slug
      isActive
      hasProfile
      roleLabel
      defaultModel
      accessState
      lastActiveAt
      template { id name }
      projects { id name }
      apiTokens { id }
      user { id name avatarUrl isAgent }
    }
    agentModels
  }
`)

/** One agent for its page (7). */
export const agentQuery = graphql(`
  query AgentPage($id: ID!) {
    agent(id: $id) {
      id
      name
      identifier
      slug
      isActive
      deactivatedAt
      hasProfile
      roleLabel
      instructions
      defaultModel
      startPrompt
      accessState
      lastActiveAt
      templateCopiedAt
      template { id name }
      projects { id name }
      apiTokens { id name createdAt lastUsedAt expiresAt }
      user { id name avatarUrl isAgent }
    }
    agentModels
    agentTemplates { id name roleLabel description defaultModel instructions }
  }
`)

/** Projects the viewer sees, with the right to manage members: the lists of projects of an agent (7.3, 11). */
export const manageableProjectsQuery = graphql(`
  query ManageableProjects {
    projects {
      id
      name
      viewerRights
      archivedAt
    }
  }
`)

export const agentTemplatesQuery = graphql(`
  query AgentTemplates {
    agentTemplates {
      id
      key
      name
      roleLabel
      description
      instructions
      defaultModel
      isBuiltin
      isModified
      agentCount
      sort
    }
    agentModels
  }
`)

export const agentTemplateQuery = graphql(`
  query AgentTemplateEdit($id: ID!) {
    agentTemplate(id: $id) {
      id
      key
      name
      roleLabel
      description
      instructions
      defaultModel
      isBuiltin
      isModified
      agentCount
    }
    agentModels
  }
`)

export const agentSharedRulesQuery = graphql(`
  query AgentSharedRules {
    agentSharedRules {
      instructions
      startPrompt
      updatedAt
      updatedBy { id name }
    }
  }
`)

/** The name and the state of every agent: the count of the dashboard hint, the link on the page of users. */
export const agentCountQuery = graphql(`
  query AgentCount {
    agents {
      id
      isActive
    }
  }
`)

export const createAgentFullMutation = graphql(`
  mutation CreateAgentFull($input: CreateAgentInput!) {
    createAgent(input: $input) {
      id
      name
      agent {
        id
        slug
        newToken { plainTextToken token { id name } }
      }
    }
  }
`)

export const updateAgentProfileMutation = graphql(`
  mutation UpdateAgentProfile($agentId: ID!, $input: UpdateAgentProfileInput!) {
    updateAgentProfile(agentId: $agentId, input: $input) {
      id
      name
      roleLabel
      instructions
      defaultModel
      startPrompt
      hasProfile
      template { id name }
      templateCopiedAt
    }
  }
`)

export const setAgentProjectsMutation = graphql(`
  mutation SetAgentProjects($agentId: ID!, $add: [ID!]!, $remove: [ID!]!) {
    setAgentProjects(agentId: $agentId, add: $add, remove: $remove) {
      agent { id projects { id name } }
      results { projectId action ok code message }
    }
  }
`)

export const deactivateAgentMutation = graphql(`
  mutation DeactivateAgent($agentId: ID!) {
    deactivateAgent(agentId: $agentId) { id isActive deactivatedAt accessState apiTokens { id } }
  }
`)

export const reactivateAgentMutation = graphql(`
  mutation ReactivateAgent($agentId: ID!) {
    reactivateAgent(agentId: $agentId) { id isActive deactivatedAt }
  }
`)

export const upsertAgentTemplateMutation = graphql(`
  mutation UpsertAgentTemplate($id: ID, $input: AgentTemplateInput!) {
    upsertAgentTemplate(id: $id, input: $input) { id name }
  }
`)

export const deleteAgentTemplateMutation = graphql(`
  mutation DeleteAgentTemplate($id: ID!) {
    deleteAgentTemplate(id: $id) { id }
  }
`)

export const resetAgentTemplateMutation = graphql(`
  mutation ResetAgentTemplate($id: ID!) {
    resetAgentTemplate(id: $id) { id name roleLabel description instructions defaultModel isModified }
  }
`)

export const updateAgentSharedRulesMutation = graphql(`
  mutation UpdateAgentSharedRules($input: AgentSharedRulesInput!) {
    updateAgentSharedRules(input: $input) {
      instructions
      startPrompt
      updatedAt
      updatedBy { id name }
    }
  }
`)

/** Only the models on offer: a new template has no template to bring them. */
export const agentTemplatesModelsQuery = graphql(`
  query AgentTemplateModels {
    agentModels
  }
`)
