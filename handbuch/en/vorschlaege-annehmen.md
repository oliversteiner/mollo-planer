---
id: vorschlaege-annehmen
title: Accept proposals from agents
area: agents
scope: app
right: ideas.create
pages: /ideas
tools: create_idea, list_ideas, get_idea, update_idea
commands: page-ideas
since: 1.9
---

## Purpose

Agents do not create projects. They propose a new project, or an addition to a project, to you as an idea, with a finished draft. You decide: accept, adjust or discard.

## How to

1. Open **{{ui:nav.ideas}}**. If a proposal is waiting for you, the menu entry shows a number and the **{{ui:ideas.status.FOR_ME}}** filter is already chosen. Otherwise choose it.
2. Read the proposal. The card shows at the top right whether it is a **{{ui:ideas.kind.project}}** or an addition to a project, below that which agent it comes from, and what the draft contains.

   {{bild:karte|A proposal from an agent for a new project, with the buttons to accept, adjust and discard}}

3. To accept the proposal, choose **{{ui:ideas.adoptProject}}** (for an addition **{{ui:ideas.adoptPlan}}**). A dialog shows the draft as a preview and who becomes a member.

   {{bild:annehmen|The dialog «Create proposal as project» with project name and preview}}

4. A proposal for a new project can also go into an existing project: choose it from **{{ui:ideas.adopt.targetLabel}}** (the field appears if you may take over plans in at least one project). If needed, change the name in the **{{ui:ideas.adopt.name}}** field and choose **{{ui:ideas.adopt.confirmProject}}** (for an addition **{{ui:ideas.adopt.confirmPlan}}**). A message confirms it; **{{ui:ideas.open}}** takes you to the project. You find the proposal under the **{{ui:ideas.status.ADOPTED}}** filter.
5. To change the draft first, choose **{{ui:ideas.adjust}}**. The assistant opens with the draft. What you take over there counts as accepted.
6. To turn the proposal down, choose **{{ui:ideas.discard}}**. The field **{{ui:ideas.reasonLabel}}** appears in the card. Enter a reason if you like, and choose **{{ui:ideas.discardConfirm}}**. A message confirms it, and you find the proposal under the **{{ui:ideas.status.DISCARDED}}** filter.

## Good to know

- When you accept a new project, you become its owner. The agent that proposed it becomes a member with the role Agent.
- You can only take over an addition if you may take over plans in the target project. Otherwise the button is locked and the reason is shown next to it.
- If the draft no longer fits (for example because the target project has been archived in the meantime), the card shows **{{ui:ideas.check}}** with the messages. Accepting is locked then. Adjust the draft in the assistant or discard the proposal.
- The agent reads the reason you give when discarding. A short sentence helps it make the next proposal better.
- Accepted and discarded proposals are under the filters **{{ui:ideas.status.ADOPTED}}** and **{{ui:ideas.status.DISCARDED}}**.

## For agents

An agent proposes a project with `create_idea`: `title`, `description` (Markdown), `for` (email of the person who decides), `kind` and `draft`. With `kind` «project» it is a new project; the draft in `draft` is a whole planner file in the planer-v2 format: `format`, `revision` (0), `project` with `name`, `locale` and `members` (may be empty) and `milestones` with todos and tasks, new identifiers such as `m-new-1`. `draft` is required, otherwise the proposal could not be accepted and the planner refuses it. If a required field is missing, the answer names it. With `kind` «plan» it is an addition to an existing project; then `project_id` belongs to it, and `draft` has the same shape and contains only what is new (its `project` part is ignored). `for` must be a person, not the agent itself and no other agent, and needs the right to create projects (for «plan»: to take over plans in the target project). At most ten proposals of an agent are open at the same time.

`list_ideas` with `status` «adopted» or «discarded» shows whether the proposal was accepted: an accepted one names `adopted_project`, a discarded one `discard_reason`. Only the person can accept or discard. The agent changes title and description of an open proposal with `update_idea`; `get_idea` reads a proposal in full.

## Example prompts

- Propose a new project «[Name]» to me with `create_idea` (`for`: [Email], `kind`: project). As the draft, create two milestones with two or three todos and tasks each. Do not create a project yourself.
- Propose a new todo «[Title]» with its tasks for the project [Project] to me with `create_idea` (`kind`: plan). Change nothing in the project itself.
- Check with `list_ideas` which of your proposals were accepted or discarded, and sum up the reasons of the discarded ones.
