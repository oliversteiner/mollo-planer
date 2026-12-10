/**
 * `mollo-planer login|logout|agent …` (Auftrag 79): sign in with the personal access, set up an agent (its own access
 * straight into the keychain) and start it with persona and shared rules, fresh from the Planer.
 *
 * Everything outside comes in through `ctx` (terminal, keychain, settings folder, network, start of a program), so the
 * tests run without a real keychain and without Claude Code.
 */
import { existsSync, statSync } from 'node:fs';
import { resolve } from 'node:path';
import { RemoteError, ToolError } from '../planer-remote.mjs';
import { launch as launchClaudeCode } from './claude-code.mjs';
import { clientFor, discoverPlaner, normalizeUrl, whoAmI } from './planer.mjs';
import { hostSettings, loadSettings, saveSettings } from './settings.mjs';
import { installAlias } from './alias.mjs';

export const AGENT_USAGE = `Agenten (Auftrag 79):
  mollo-planer login <adresse>     Meldet dich bei einem Planer an: dein persönlicher Zugang (Profil › Zugang für Claude)
                                   kommt verdeckt in den Schlüsselbund, nie in eine Datei
  mollo-planer logout [adresse]    Entfernt deinen Zugang aus dem Schlüsselbund
  mollo-planer agent setup [kennung] [--new-token] [--dir <ordner>]
                                   Richtet einen Agenten ein: eigener Zugang direkt in den Schlüsselbund, Arbeitsordner
  mollo-planer agent [kennung] [--model <modell>] [--dir <ordner>] [--remote | --no-remote]
                                   Startet den Agenten in Claude Code; ohne Kennung: Menü Agent → Ordner → Modell
  mollo-planer agent --alias       Richtet den Kurzbefehl «agent» in deiner Shell ein
  mollo-planer config remote-control on|off
                                   Vorgabe für Remote Control beim Start
  Mehrere Planer: --planer <adresse> wählt einen; sonst gilt der zuletzt angemeldete.`;

/** Launchers by the agent's tool; only Claude Code so far. */
const ADAPTERS = { claude_code: launchClaudeCode };

const MODELS = ['sonnet', 'opus', 'haiku'];

/** ✓ and ✗ only where the terminal speaks UTF-8; otherwise "ok" and "Fehler:". */
function marks(ctx) {
  const locale = String(ctx.env?.LC_ALL || ctx.env?.LC_CTYPE || ctx.env?.LANG || '');
  return /utf-?8/i.test(locale) ? { ok: '✓', fail: '✗' } : { ok: 'ok', fail: 'Fehler:' };
}

/** One calm line that says what has happened (ok) or what is going on now. */
function step(ctx, text, good = true) {
  ctx.io.out(`${good ? marks(ctx).ok : '…'} ${text}`);
}

class Stop extends Error {
  constructor(message, exit = 1) {
    super(message);
    this.exit = exit;
  }
}

function option(args, name) {
  const index = args.indexOf(name);
  if (index === -1) {
    return undefined;
  }
  const value = args[index + 1];
  if (value === undefined || value.startsWith('--')) {
    throw new Stop(`${name} braucht einen Wert.`);
  }
  args.splice(index, 2);
  return value;
}

function flag(args, name) {
  const index = args.indexOf(name);
  if (index === -1) {
    return false;
  }
  args.splice(index, 1);
  return true;
}

function sessionSettings(ctx) {
  return loadSettings(ctx.settingsDir);
}

/** The Planer of a command: --planer, else the last one signed in. */
async function currentPlaner(ctx, settings, choice) {
  let host = settings.current;
  if (choice) {
    host = new URL(normalizeUrl(choice)).host;
  }
  const saved = host ? settings.hosts[host] : null;
  if (!saved?.login) {
    throw new Stop(choice ? `Bei ${host} bist du nicht angemeldet. Zuerst: mollo-planer login ${choice}` : 'Du bist bei keinem Planer angemeldet. Zuerst: mollo-planer login <adresse des Planers>');
  }
  let planer;
  try {
    planer = await discoverPlaner(saved.url, { fetch: ctx.fetch });
  } catch (error) {
    throw new Stop(`${error.message} Ohne den Planer startet kein Agent (keine alten Anweisungen).`, error.exit ?? 6);
  }
  versionHint(ctx, planer);
  const token = ctx.keychain().get(planer.host, saved.login);
  if (!token) {
    throw new Stop(`Dein Zugang für ${planer.host} fehlt im Schlüsselbund. Neu anmelden: mollo-planer login ${saved.url}`);
  }
  return { planer, token, saved };
}

/** Says when the Planer offers a newer build of this tool than the one installed. */
function versionHint(ctx, planer) {
  if (ctx.build && planer.build && String(planer.build) > String(ctx.build)) {
    ctx.io.err(`Hinweis: Der Planer hat eine neuere Version von mollo-planer (${planer.version ?? planer.build}). Aktualisieren: npm i -g ${planer.url}/cli/mollo-planer.tgz`);
  }
}

async function launchConfig(ctx, planer, token) {
  try {
    return await clientFor(planer, token, { fetch: ctx.fetch }).call('agent_launch_config', {});
  } catch (error) {
    if (error instanceof ToolError || /Unknown tool|agents\.manage/i.test(error.message)) {
      throw new Stop('Dir fehlt das Recht «Agenten verwalten» (agents.manage). Ein Admin kann es dir über eine Rolle geben (Administration › Rollen).');
    }
    if (error instanceof RemoteError && error.kind === 'auth') {
      throw new Stop(`Dein Zugang für ${planer.host} gilt nicht mehr. Neuer Zugang im Profil, dann: mollo-planer login ${planer.url}`);
    }
    if (error instanceof RemoteError && error.kind === 'forbidden') {
      throw new Stop(error.message);
    }
    if (error instanceof RemoteError) {
      throw new Stop(`${error.message} Ohne den Planer startet kein Agent (keine alten Anweisungen).`, 6);
    }
    throw error;
  }
}

const agentLabel = (agent) => `${agent.name}${agent.templateName || agent.roleLabel ? ` (${agent.templateName || agent.roleLabel})` : ''}`;

/** Labels of the menu; equal labels get the identifier ("Bob (Coder) · bob-2"). */
function agentLabels(agents) {
  const labels = agents.map(agentLabel);
  return labels.map((label, index) => (labels.filter((other) => other === label).length > 1 ? `${label} · ${agents[index].slug}` : label));
}

async function chooseAgent(ctx, config, slug) {
  const active = config.agents.filter((agent) => agent.isActive);
  if (slug) {
    const agent = config.agents.find((candidate) => candidate.slug === slug.toLowerCase());
    if (!agent) {
      throw new Stop(`Kein Agent mit der Kennung «${slug}». Vorhanden: ${active.map((candidate) => candidate.slug).join(', ') || 'keiner'}.`);
    }
    if (!agent.isActive) {
      throw new Stop(`${agent.name} ist deaktiviert. Ein Admin kann den Agenten im Planer wieder aktivieren.`);
    }
    return agent;
  }
  if (active.length === 0) {
    throw new Stop('Es gibt noch keinen aktiven Agenten. Lege zuerst im Planer einen an (Administration › Agenten).');
  }
  if (!ctx.io.interactive) {
    throw new Stop('Welcher Agent? Kennung angeben, zum Beispiel: mollo-planer agent bob');
  }
  return active[await ctx.io.choose('Agent:', agentLabels(active))];
}

function checkedDir(dir) {
  const path = resolve(dir);
  if (!existsSync(path) || !statSync(path).isDirectory()) {
    throw new Stop(`Ordner nicht gefunden: ${path}`);
  }
  return path;
}

function computerName(ctx) {
  return `cli-${ctx.hostname().toLowerCase().split('.')[0].replace(/[^a-z0-9-]+/g, '-')}`.slice(0, 60);
}

async function runLogin(ctx, args) {
  const planer = await discoverPlaner(args[0], { fetch: ctx.fetch });
  versionHint(ctx, planer);
  const keychain = ctx.keychain();
  const token = (await ctx.io.askHidden(`Persönlicher Zugang für ${planer.host} (Profil › Zugang für Claude, Eingabe bleibt verdeckt)`)).trim();
  if (!token) {
    throw new Stop('Kein Zugang eingegeben.');
  }
  step(ctx, 'Zugang erhalten, prüfe beim Planer …');
  const account = await whoAmI(planer, token, { fetch: ctx.fetch });
  if (!account) {
    throw new Stop('Der Planer kennt diesen Zugang nicht (ungültig oder abgelaufen). Neuer Zugang: Profil › Zugang für Claude.');
  }
  if (account.is_agent) {
    throw new Stop(`Das ist der Zugang des Agenten ${account.name}, nicht deiner. Melde dich mit deinem persönlichen Zugang an.`);
  }
  step(ctx, `Zugang gültig: angemeldet als ${account.name}.`);
  keychain.set(planer.host, account.email, token);

  const settings = sessionSettings(ctx);
  const saved = hostSettings(settings, planer.host);
  if (saved.login && saved.login !== account.email) {
    keychain.delete(planer.host, saved.login);
  }
  Object.assign(saved, { url: planer.url, mcpUrl: planer.mcpUrl, login: account.email, name: account.name });
  settings.current = planer.host;
  saveSettings(ctx.settingsDir, settings);
  step(ctx, `Angemeldet bei ${planer.host}. Der Zugang liegt im ${keychain.kind}.`);
  return 0;
}

async function runLogout(ctx, args) {
  const settings = sessionSettings(ctx);
  const host = args[0] ? new URL(normalizeUrl(args[0])).host : settings.current;
  const saved = host ? settings.hosts[host] : null;
  if (!saved?.login) {
    ctx.io.out(host ? `Bei ${host} warst du nicht angemeldet.` : 'Du warst bei keinem Planer angemeldet.');
    return 0;
  }
  ctx.keychain().delete(host, saved.login);
  delete saved.login;
  delete saved.name;
  if (settings.current === host) {
    settings.current = Object.keys(settings.hosts).find((other) => settings.hosts[other].login) ?? null;
  }
  saveSettings(ctx.settingsDir, settings);
  ctx.io.out(`Abgemeldet bei ${host}. Die Zugänge deiner Agenten bleiben im Schlüsselbund; widerrufen auf der Seite des Agenten im Planer.`);
  return 0;
}

async function runSetup(ctx, args) {
  const newToken = flag(args, '--new-token');
  const dirOption = option(args, '--dir');
  const choice = option(args, '--planer');
  const settings = sessionSettings(ctx);
  const { planer, token, saved } = await currentPlaner(ctx, settings, choice);
  const keychain = ctx.keychain();
  step(ctx, `Hole deine Agenten von ${planer.host} …`, false);
  const config = await launchConfig(ctx, planer, token);
  const agent = await chooseAgent(ctx, config, args[0]);
  step(ctx, `Agent gewählt: ${agentLabel(agent)}.`);
  const remembered = saved.agents[agent.slug] ?? {};

  const existing = keychain.get(planer.host, agent.identifier);
  const holder = existing ? await whoAmI(planer, existing, { fetch: ctx.fetch }) : null;
  const valid = holder !== null && String(holder.id) === String(agent.id);

  let tokenId = remembered.tokenId ?? null;
  if (valid && !newToken) {
    step(ctx, `${agent.name}: Der Zugang im Schlüsselbund gilt noch, er bleibt. Neuer Zugang: --new-token.`);
  } else {
    const password = await ctx.io.askHidden(`Dein Passwort für ${planer.host} (bestätigt den neuen Zugang für ${agent.name})`);
    if (!password) {
      throw new Stop('Ohne Passwort entsteht kein Zugang.');
    }
    step(ctx, `Passwort erhalten, erzeuge den Zugang für ${agent.name} …`);
    const client = clientFor(planer, token, { fetch: ctx.fetch });
    let made;
    try {
      made = await client.call('create_agent_token', { agent: agent.slug, name: computerName(ctx), password });
    } catch (error) {
      throw new Stop(error instanceof ToolError ? `Der Planer hat keinen Zugang erzeugt: ${error.message}` : error.message);
    }
    keychain.set(planer.host, agent.identifier, made.token);
    if (newToken && valid && tokenId && tokenId !== made.token_id) {
      try {
        await client.call('revoke_agent_token', { agent: agent.slug, token_id: String(tokenId), password });
        step(ctx, `${agent.name}: Der alte Zugang ist widerrufen.`);
      } catch (error) {
        ctx.io.err(`Der alte Zugang ist nicht widerrufen (${error.message}). Widerrufen auf der Seite des Agenten im Planer.`);
      }
    } else if (newToken && valid) {
      ctx.io.err('Den alten Zugang kennt mollo-planer nicht (anderer Rechner?). Er bleibt gültig, bis du ihn auf der Seite des Agenten widerrufst.');
    }
    tokenId = made.token_id;
    step(ctx, `Zugang für ${agent.name} erzeugt («${made.name}») und im ${keychain.kind} gespeichert${made.expires_at ? ` (gültig bis ${made.expires_at.slice(0, 10)})` : ''}.`);
  }

  const dir = checkedDir(dirOption ?? (ctx.io.interactive ? await ctx.io.ask('Arbeitsordner', remembered.dir ?? ctx.cwd) : remembered.dir ?? ctx.cwd));
  saved.agents[agent.slug] = { ...remembered, identifier: agent.identifier, dir, tokenId: tokenId === null ? undefined : String(tokenId) };
  saveSettings(ctx.settingsDir, settings);
  step(ctx, `Arbeitsordner gemerkt: ${dir}`);
  step(ctx, `${agent.name} ist eingerichtet. Starten: mollo-planer agent ${agent.slug}`);
  return 0;
}

async function runStart(ctx, args) {
  const model = option(args, '--model');
  const dirOption = option(args, '--dir');
  const choice = option(args, '--planer');
  const remoteOn = flag(args, '--remote');
  const remoteOff = flag(args, '--no-remote');
  const unknown = args.find((arg) => arg.startsWith('--'));
  if (unknown) {
    throw new Stop(`Unbekannte Option: ${unknown}\n\n${AGENT_USAGE}`);
  }
  const slug = args[0];
  const settings = sessionSettings(ctx);
  const { planer, token, saved } = await currentPlaner(ctx, settings, choice);
  // Always fresh from the Planer: no start with an old text.
  const config = await launchConfig(ctx, planer, token);
  const agent = await chooseAgent(ctx, config, slug);
  const adapter = ADAPTERS[agent.tool];
  if (!adapter) {
    throw new Stop(`${agent.name} arbeitet mit «${agent.tool}». mollo-planer startet bisher nur Claude Code (claude_code).`);
  }
  const remembered = saved.agents[agent.slug] ?? {};
  const agentToken = ctx.keychain().get(planer.host, agent.identifier);
  if (!agentToken) {
    throw new Stop(`${agent.name} ist auf diesem Rechner noch nicht eingerichtet. Zuerst: mollo-planer agent setup ${agent.slug}`);
  }

  const menu = !slug && ctx.io.interactive;
  const dir = checkedDir(dirOption ?? (menu ? await ctx.io.ask('Ordner', remembered.dir ?? ctx.cwd) : remembered.dir ?? ctx.cwd));
  let chosenModel = model ?? agent.defaultModel;
  if (!model && menu) {
    const models = [...new Set([agent.defaultModel, ...MODELS])];
    chosenModel = models[await ctx.io.choose('Modell:', models)];
  }

  if (!saved.trusted) {
    ctx.io.out(`Die Anweisungen für ${agent.name} (Persona und Gemeinsame Regeln) kommen vom Planer ${planer.url}.`);
    if (!ctx.io.interactive || !(await ctx.io.confirm('Diesem Planer vertrauen und Agenten mit seinen Anweisungen starten?'))) {
      throw new Stop('Nicht gestartet. Einmal im Terminal bestätigen, danach merkt sich mollo-planer den Planer.');
    }
    saved.trusted = true;
  }
  saved.agents[agent.slug] = { ...remembered, identifier: agent.identifier, dir };
  saveSettings(ctx.settingsDir, settings);

  const remoteControl = remoteOn || (!remoteOff && Boolean(settings.remoteControl));
  const call = adapter({ agent, sharedRules: config.sharedRules, planer, token: agentToken, model: chosenModel, dir, remoteControl, env: ctx.env });
  ctx.io.err(`→ ${agentLabel(agent)} · ${chosenModel} · ${dir}${call.connector.source === 'repo' ? ` · Connector aus .mcp.json («${call.connector.name}»)` : ''}`);
  return ctx.spawn(call.command, call.args, { cwd: call.cwd, env: call.env });
}

async function runConfig(ctx, args) {
  const [key, value] = args;
  if (key !== 'remote-control' || !['on', 'off'].includes(value)) {
    throw new Stop('Verwendung: mollo-planer config remote-control on|off');
  }
  const settings = sessionSettings(ctx);
  settings.remoteControl = value === 'on';
  saveSettings(ctx.settingsDir, settings);
  ctx.io.out(`Remote Control beim Start: ${value === 'on' ? 'ein' : 'aus'} (für einen Start: --remote, --no-remote).`);
  return 0;
}

export const AGENT_COMMANDS = ['login', 'logout', 'agent', 'config'];

/** Runs one of AGENT_COMMANDS; returns the exit code. */
export async function runAgentCommand(command, argv, ctx) {
  const args = [...argv];
  try {
    if (command === 'login') {
      return await runLogin(ctx, args);
    }
    if (command === 'logout') {
      return await runLogout(ctx, args);
    }
    if (command === 'config') {
      return await runConfig(ctx, args);
    }
    if (flag(args, '--alias')) {
      return await installAlias(ctx);
    }
    if (args[0] === 'setup') {
      return await runSetup(ctx, args.slice(1));
    }
    if (args[0] === '--help' || args[0] === '-h') {
      ctx.io.out(AGENT_USAGE);
      return 0;
    }
    return await runStart(ctx, args);
  } catch (error) {
    ctx.io.err(`${marks(ctx).fail} ${error.message}`);
    return error.exit ?? (error instanceof RemoteError ? error.exit : 1);
  }
}
