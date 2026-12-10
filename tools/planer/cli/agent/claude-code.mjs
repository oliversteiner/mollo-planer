/**
 * Adapter for Claude Code (tool `claude_code`, Auftrag 79 C). Builds the call of `claude`; the runner starts it.
 * Checked against Claude Code 2.1 (`claude --help`): --model, --name, --append-system-prompt, --mcp-config,
 * --remote-control [name], and the start prompt as the last argument.
 *
 * The access of the agent goes only into the environment of the child, never into an argument. The connector:
 * - the working folder's `.mcp.json` already has a server for this Planer (as this repository has): no second entry;
 *   the variable its Authorization header names gets the agent's access (two servers for the same Planer would show
 *   every tool twice, maybe with two different accounts);
 * - else one server through --mcp-config that reads the access from the environment (${MOLLOPLANER_TOKEN}).
 */
import { existsSync, readFileSync } from 'node:fs';
import { join } from 'node:path';

export const TOKEN_VARIABLE = 'MOLLOPLANER_TOKEN';
export const URL_VARIABLE = 'MOLLOPLANER_MCP_URL';

/** Variables of the parent that may hold an access of somebody else: never handed to the agent. */
const FOREIGN_ACCESS = /^(MOLLOPLANER_.*TOKEN|MOLLO_PLANER_TOKEN)$/;

function expand(text, env) {
  return String(text ?? '').replace(/\$\{([A-Z0-9_]+)(?::-([^}]*))?\}/gi, (_, name, fallback) => env[name] ?? fallback ?? '');
}

const sameServer = (a, b) => a.replace(/\/+$/, '').toLowerCase() === b.replace(/\/+$/, '').toLowerCase();

/**
 * The server of the working folder's `.mcp.json` that points at this Planer, as { name, tokenVariable }, or null.
 * `names` are all server names of the file (to avoid a clash with our own entry).
 */
export function repoPlanerServer(dir, mcpUrl, env) {
  const file = join(dir, '.mcp.json');
  if (!existsSync(file)) {
    return { match: null, names: [] };
  }
  let servers;
  try {
    servers = JSON.parse(readFileSync(file, 'utf8')).mcpServers ?? {};
  } catch {
    return { match: null, names: [] };
  }
  const childEnv = { ...env, [URL_VARIABLE]: mcpUrl };
  for (const [name, server] of Object.entries(servers)) {
    if (typeof server?.url !== 'string' || !sameServer(expand(server.url, childEnv), mcpUrl)) {
      continue;
    }
    const header = Object.entries(server.headers ?? {}).find(([key]) => key.toLowerCase() === 'authorization')?.[1] ?? '';
    const variable = /\$\{([A-Z0-9_]+)\}/i.exec(header)?.[1] ?? null;
    return { match: { name, tokenVariable: variable }, names: Object.keys(servers) };
  }
  return { match: null, names: Object.keys(servers) };
}

/** The system text: shared rules first, then the persona (Auftrag 76: the shared rules come before the persona). */
export function systemText({ agent, sharedRules, planerUrl }) {
  const role = agent.roleLabel || agent.templateName;
  return [
    `Diese Anweisungen kommen vom Mollo Planer ${planerUrl}. Du bist der Agent «${agent.name}»${role ? ` (${role})` : ''}, Kennung ${agent.identifier}.`,
    sharedRules?.trim() ? `# Gemeinsame Regeln\n\n${sharedRules.trim()}` : '',
    agent.instructions?.trim() ? `# Persona: ${agent.name}\n\n${agent.instructions.trim()}` : '',
  ].filter(Boolean).join('\n\n');
}

/**
 * The call: { command, args, env, cwd, connector }. `env` is the parent's environment without foreign accesses, plus
 * the access of this agent and the address of the MCP server.
 */
export function launch({ agent, sharedRules, planer, token, model, dir, remoteControl, env = process.env }) {
  const sessionName = `${agent.name}${agent.roleLabel || agent.templateName ? ` (${agent.roleLabel || agent.templateName})` : ''}`;
  const childEnv = Object.fromEntries(Object.entries(env).filter(([key]) => !FOREIGN_ACCESS.test(key)));
  childEnv[TOKEN_VARIABLE] = token;
  childEnv[URL_VARIABLE] = planer.mcpUrl;

  const { match, names } = repoPlanerServer(dir, planer.mcpUrl, env);
  const args = [];
  let connector;
  if (match) {
    if (match.tokenVariable) {
      childEnv[match.tokenVariable] = token;
    }
    connector = { source: 'repo', name: match.name };
  } else {
    const name = names.includes('mollo-planer') ? `mollo-planer-${planer.host.replace(/[^a-z0-9]+/gi, '-')}` : 'mollo-planer';
    const config = { mcpServers: { [name]: { type: 'http', url: planer.mcpUrl, headers: { Authorization: `Bearer \${${TOKEN_VARIABLE}}` } } } };
    // Variadic option: it comes first, so the following options end it.
    args.push('--mcp-config', JSON.stringify(config));
    connector = { source: 'cli', name };
  }
  if (remoteControl) {
    args.push('--remote-control', sessionName);
  }
  args.push('--model', model, '--name', sessionName, '--append-system-prompt', systemText({ agent, sharedRules, planerUrl: planer.url }));
  if (agent.startPrompt?.trim()) {
    args.push('--', agent.startPrompt.trim());
  }

  return { command: 'claude', args, env: childEnv, cwd: dir, connector };
}
