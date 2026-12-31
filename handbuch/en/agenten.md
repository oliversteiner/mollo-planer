---
id: agenten
title: Use an agent
area: agents
scope: core
right: agents.manage
pages: /admin/agents, /admin/agents/[id], /admin/agents/templates/[id], /admin/users
tools:
commands: page-agents, page-users, agents-create, agents-template-create, agents-rules, agents-launch, agent-copy-launch, agent-create-token
functions: agent.create, agent.set-projects, agent.edit-persona, agent.start, agent.edit-rules, agent.create-token, agent.storeToken, agent.deactivate
since: 1.9
---

## Purpose

An agent is an account of its own for Claude. It works through the connector (MCP) in the projects you assign it to, with its persona and the shared rules. You create it in the planner and start it on your own computer with the `mollo-planer` program.

## How to

1. Open **{{ui:nav.admin}} → {{ui:nav.agents}}** and choose the **{{ui:agents.tabs.templates}}** tab. The cards show the templates, for example «Coordinator», «Coder», «UX/UI» and «Docs».

   {{bild:vorlagen|The «Templates» tab with the four built-in templates}}

2. {{anchor:agent.create}} On the card of the template that fits, choose **{{ui:agents.templates.use}}**. The **{{ui:agents.new.title}}** dialog opens with the template at the top.
3. Enter a name in the **{{ui:agents.new.name}}** field.
4. {{anchor:agent.set-projects}} Under **{{ui:agents.projects.title}}**, turn on the projects the agent is to work in.
5. Under **{{ui:agents.new.model}}**, keep the template's model or select another one.

   {{bild:dialog|The «Create agent» dialog with name, projects and default model}}

6. Choose **{{ui:agents.new.submit}}**. The dialog closes, and the agent is listed on the **{{ui:agents.tabs.agents}}** tab.
7. {{anchor:agent.edit-persona}} To adjust its instructions, choose its name in the list. The agent's page opens with the sections **{{ui:agents.persona.title}}**, **{{ui:agents.projects.title}}** and **{{ui:agents.access.title}}**. Change what you need and choose **{{ui:agents.persona.save}}**.
8. {{anchor:agent.start}} Open **{{ui:nav.admin}} → {{ui:nav.agents}}** again and choose the **{{ui:agents.tabs.launch}}** tab. The page shows the commands for your computer, each with a button with the copy icon (**{{ui:agents.launch.copy}}**).

   {{bild:einsetzen|The «Use an agent» tab with the steps and commands}}

9. On your computer, once: copy the command under **{{ui:agents.launch.install}}** and run it in the terminal. Afterwards the `mollo-planer` command exists. It needs Node 20 or newer.
10. On your computer, once per planner: copy the command under **{{ui:agents.launch.login}}** and run it. Enter your personal access (**{{ui:profile.title}} → {{ui:claude.title}}**). The input stays hidden, and the access goes into the keychain.
11. On your computer, once per agent: under **{{ui:agents.launch.setup}}**, select the agent in the **{{ui:agents.launch.agent}}** field, copy the command and run it. Enter your planner password and the working folder the agent is to work in. The agent's access goes into the keychain.
12. To work: run the command under **{{ui:agents.launch.start}}**, for example `mollo-planer agent [identifier]`. On the first start you confirm once that instructions may come from this planner. Claude Code starts in the working folder, and the agent sees its tasks in the planner. Without an identifier, `mollo-planer agent` asks for agent, folder and model in turn.

## Good to know

- An agent made from a template gets a copy of its instructions. If you change the template later, the agent stays as it is; if you change the agent, the template stays as it is.
- {{anchor:agent.edit-rules}} What applies to all agents is on the **{{ui:agents.tabs.rules}}** tab. Every agent gets these rules first when it starts, then its persona. Adjust them before you start the first agent.
- Without a project the agent sees nothing. You assign projects in the dialog or later on the agent's page under **{{ui:agents.projects.title}}**. Only projects in which you may manage members are listed there.
- An agent's access is a secret. `mollo-planer` keeps it in the keychain, never in a file. With steps 11 and 12 you have nothing to store yourself: `mollo-planer agent setup` does that on macOS and Linux.
- {{anchor:agent.create-token}} {{anchor:agent.storeToken}} You only need an access to copy if you connect the agent by hand, for example with a `.mcp.json` of your own instead of the start command. Create it on the agent's page under **{{ui:agents.access.title}}**; it is shown only once. Below it you find **{{ui:agents.tokenStore.title}}**, with the commands for macOS, Linux and WSL 2. You also find this guide in the **{{ui:agents.new.title}}** dialog, if you turn on **{{ui:agents.new.createToken}}** there. Claude Desktop reads no keychain; the guide under `/mcp/` applies there.
- If `mollo-planer agent` reports that the agent is not set up yet, step 11 is missing on this computer.
- {{anchor:agent.deactivate}} When you no longer need an agent: its page, **{{ui:agents.deactivate.title}}**. All its accesses are revoked; its tasks and comments stay with it. You can reactivate it later.
- **{{ui:nav.admin}} → {{ui:nav.users}}** lists only people. You create and manage agents here under **{{ui:nav.agents}}**; the users page points to it.
- `mollo-planer` runs on macOS (keychain) and Linux (Secret Service). `mollo-planer agent --alias` sets up the short command `agent`.

## For agents

An agent creates no agents and no accesses for others. At the start of every session it checks with `whoami` that it works with its own account, and with `list_projects` which projects it sees. If a project is missing, it asks a person with the right «Manage agents» to assign it. It receives its persona and the shared rules when `mollo-planer` starts it; it cannot change them.

## Example prompts

- Check with `whoami` who you work as, and name the projects you see with `list_projects`.
- Read your open tasks in the project [Project] with `list_tasks` (assignee «me») and tell me which one you would start with and why. Change nothing yet.
- Set the task [Identifier] to «in_progress», work through it and write a short report as a comment on the task at the end.
