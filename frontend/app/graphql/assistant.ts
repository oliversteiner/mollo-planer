import { graphql } from '~/graphql/generated'

/** The next step of a plan from the chat: reply, buttons, the plan (canonical text) and the preview (dry run, appendOnly). */
export const draftPlanMutation = graphql(`
  mutation DraftPlan($messages: [PlanChatMessageInput!]!, $projectId: ID, $templateId: ID, $targetKind: PlanTargetKind, $currentPlan: String, $ideaId: ID) {
    draftPlan(messages: $messages, projectId: $projectId, templateId: $templateId, targetKind: $targetKind, currentPlan: $currentPlan, ideaId: $ideaId) {
      reply
      plan
      projectId
      templateId
      hints
      newLabels { key name category color }
      choices { kind label detail value recommended }
      preview {
        ok
        dryRun
        projectId
        changes { kind path id fields title }
        errors { path kind message }
        warnings { path email message }
      }
    }
  }
`)

/** The idea the assistant is opened with: its saved draft goes straight into the preview (Auftrag 121 C5a). */
export const assistantIdeaQuery = graphql(`
  query AssistantIdea($id: ID!) {
    idea(id: $id) { id draft project { id } }
  }
`)
