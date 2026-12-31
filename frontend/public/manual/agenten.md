# Use an agent

- Right: agents.manage
- Tools: –
- Pages of the app: /admin/agents, /admin/agents/[id], /admin/agents/templates/[id], /admin/users
- Functions: agent.create, agent.set-projects, agent.edit-persona, agent.start, agent.edit-rules, agent.create-token, agent.storeToken, agent.deactivate

## Purpose

An agent is an account of its own for Claude. It works through the connector (MCP) in the projects you assign it to, with its persona and the shared rules. You create it in the planner and start it on your own computer with the `mollo-planer` program.

## Good to know

- An agent made from a template gets a copy of its instructions. If you change the template later, the agent stays as it is; if you change the agent, the template stays as it is.
- What applies to all agents is on the **Shared rules** tab. Every agent gets these rules first when it starts, then its persona. Adjust them before you start the first agent.
- Without a project the agent sees nothing. You assign projects in the dialog or later on the agent's page under **Projects**. Only projects in which you may manage members are listed there.
- An agent's access is a secret. `mollo-planer` keeps it in the keychain, never in a file. With steps 11 and 12 you have nothing to store yourself: `mollo-planer agent setup` does that on macOS and Linux.
- You only need an access to copy if you connect the agent by hand, for example with a `.mcp.json` of your own instead of the start command. Create it on the agent's page under **Access**; it is shown only once. Below it you find **Store this token in your keychain**, with the commands for macOS, Linux and WSL 2. You also find this guide in the **Create agent** dialog, if you turn on **Create access here now** there. Claude Desktop reads no keychain; the guide under `/mcp/` applies there.
- If `mollo-planer agent` reports that the agent is not set up yet, step 11 is missing on this computer.
- When you no longer need an agent: its page, **Deactivate agent**. All its accesses are revoked; its tasks and comments stay with it. You can reactivate it later.
- **Administration → Users** lists only people. You create and manage agents here under **Agents**; the users page points to it.
- `mollo-planer` runs on macOS (keychain) and Linux (Secret Service). `mollo-planer agent --alias` sets up the short command `agent`.

## For agents

An agent creates no agents and no accesses for others. At the start of every session it checks with `whoami` that it works with its own account, and with `list_projects` which projects it sees. If a project is missing, it asks a person with the right «Manage agents» to assign it. It receives its persona and the shared rules when `mollo-planer` starts it; it cannot change them.

## Example prompts

- Check with `whoami` who you work as, and name the projects you see with `list_projects`.
- Read your open tasks in the project \[Project\] with `list_tasks` (assignee «me») and tell me which one you would start with and why. Change nothing yet.
- Set the task \[Identifier\] to «in\_progress», work through it and write a short report as a comment on the task at the end.
