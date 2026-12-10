import { test } from 'node:test';
import assert from 'node:assert/strict';
import { mkdirSync, mkdtempSync, readFileSync, readdirSync, statSync, writeFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { runAgentCommand } from '../cli/agent/commands.mjs';
import { KeychainError, entryName, memoryKeychain, quoteForSecurity, systemKeychain } from '../cli/agent/keychain.mjs';
import { launch, repoPlanerServer } from '../cli/agent/claude-code.mjs';
import { ALIAS_LINE, existingAgent } from '../cli/agent/alias.mjs';
import { settingsDir } from '../cli/agent/settings.mjs';

/**
 * Auftrag 79: login, agent setup and the start, with a keychain in memory, a Planer made of a fake fetch and a fake
 * `claude`. What is checked first: no secret in an argument, the access only in the environment of the child, no
 * secret in a file.
 */

const PERSON_TOKEN = '7|person-secret-aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa';
const PASSWORD = 'correct horse battery';

function planerServer({ right = true, online = true, refuse = null } = {}) {
  const state = {
    tokens: new Map([[PERSON_TOKEN, { id: '1', name: 'Ada Admin', email: 'ada@example.test', is_agent: false }]]),
    made: 0,
    revoked: [],
    calls: [],
  };
  const agents = [
    { id: '21', name: 'Bob', identifier: 'bob@agent.invalid', slug: 'bob', isActive: true, hasProfile: true, roleLabel: 'Coder', templateName: 'Coder', defaultModel: 'sonnet', tool: 'claude_code', instructions: 'Du baust die Web-App.', startPrompt: 'Bob, weiter.', projects: [] },
    { id: '22', name: 'Bob', identifier: 'bob-2@agent.invalid', slug: 'bob-2', isActive: true, hasProfile: true, roleLabel: 'Coder', templateName: 'Coder', defaultModel: 'opus', tool: 'claude_code', instructions: 'Zweiter Bob.', startPrompt: 'Bob, weiter.', projects: [] },
    { id: '23', name: 'Kim', identifier: 'kim@agent.invalid', slug: 'kim', isActive: true, hasProfile: true, roleLabel: null, templateName: null, defaultModel: 'sonnet', tool: 'codex', instructions: '', startPrompt: '', projects: [] },
    { id: '24', name: 'Old', identifier: 'old@agent.invalid', slug: 'old', isActive: false, hasProfile: true, roleLabel: null, templateName: null, defaultModel: 'sonnet', tool: 'claude_code', instructions: '', startPrompt: '', projects: [] },
  ];
  const json = (status, body) => ({ ok: status < 300, status, headers: { get: () => null }, json: async () => body });
  const text = (payload, isError = false) => json(200, { jsonrpc: '2.0', id: 1, result: { content: [{ type: 'text', text: typeof payload === 'string' ? payload : JSON.stringify(payload) }], isError } });

  async function fetch(url, init = {}) {
    if (!online) {
      throw Object.assign(new TypeError('fetch failed'), { cause: { code: 'ECONNREFUSED' } });
    }
    if (url.endsWith('/cli/version.json')) {
      return json(200, { version: '1.2.0', build: '2026-12-10T10:00:00Z', mcpUrl: 'https://api.planer.test/mcp' });
    }
    const body = JSON.parse(init.body);
    const token = init.headers.Authorization.replace(/^Bearer /, '');
    const account = state.tokens.get(token);
    if (!account) {
      return json(401, {});
    }
    if (body.method === 'initialize') {
      return json(200, { jsonrpc: '2.0', id: body.id, result: {} });
    }
    const { name, arguments: args } = body.params;
    state.calls.push({ name, args });
    if (name === 'whoami') {
      return text(account);
    }
    if (refuse) {
      return json(refuse.status, refuse.body ?? {});
    }
    if (!right || account.is_agent) {
      return text('Needs the right agents.manage.', true);
    }
    if (name === 'agent_launch_config') {
      return text({ mcpUrl: 'https://api.planer.test/mcp', sharedRules: 'Arbeite sauber.', agents });
    }
    if (args.password !== PASSWORD) {
      return text('The password is wrong.', true);
    }
    const agent = agents.find((candidate) => candidate.slug === args.agent);
    if (name === 'create_agent_token') {
      state.made += 1;
      const secret = `${30 + state.made}|agent-secret-${state.made}-bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb`;
      state.tokens.set(secret, { id: agent.id, name: agent.name, email: agent.identifier, is_agent: true });
      return text({ agent: { id: agent.id, name: agent.name, slug: agent.slug }, token_id: String(30 + state.made), name: args.name, expires_at: '2027-03-10T00:00:00Z', token: secret });
    }
    if (name === 'revoke_agent_token') {
      state.revoked.push(args.token_id);
      return text({ revoked: true });
    }
    return text('Unknown tool', true);
  }

  return { fetch, state };
}

/** A terminal with prepared answers. Hidden answers are kept apart, to check they were asked hidden. */
function scriptedIo({ hidden = [], lines = [], choices = [], confirms = [], interactive = true } = {}) {
  const io = {
    output: [],
    hiddenAsked: [],
    interactive,
    out: (line) => io.output.push(line),
    err: (line) => io.output.push(line),
    async ask(question, fallback = '') {
      return lines.length ? lines.shift() || fallback : fallback;
    },
    async askHidden(question) {
      io.hiddenAsked.push(question);
      return hidden.shift() ?? '';
    },
    async choose() {
      return choices.shift() ?? 0;
    },
    async confirm() {
      return confirms.shift() ?? false;
    },
  };
  return io;
}

function setupContext({ server = planerServer(), io = scriptedIo(), keychain = memoryKeychain(), cwd } = {}) {
  const home = mkdtempSync(join(tmpdir(), 'mollo-planer-agent-'));
  const work = cwd ?? join(home, 'work');
  mkdirSync(work, { recursive: true });
  const spawned = [];
  const ctx = {
    io,
    keychain: () => keychain,
    settingsDir: join(home, 'config'),
    fetch: server.fetch,
    env: { HOME: home, PATH: '/usr/bin', SHELL: '/bin/zsh', MOLLOPLANER_STUARD_TOKEN: 'foreign-secret', MOLLOPLANER_TOKEN: 'foreign-too' },
    cwd: work,
    hostname: () => 'Olivers-Mac.local',
    now: () => new Date('2026-12-10T12:00:00Z'),
    spawn: async (command, args, options) => {
      spawned.push({ command, args, options });
      return 0;
    },
    build: '2026-12-01T00:00:00Z',
  };
  return { ctx, server, keychain, spawned, home, work };
}

const run = (ctx, command, ...args) => runAgentCommand(command, args, ctx);

/** Every file under a folder, as text. */
function filesUnder(dir) {
  return readdirSync(dir, { recursive: true }).map((name) => join(dir, name)).filter((path) => statSync(path).isFile()).map((path) => readFileSync(path, 'utf8'));
}

function allSecrets(server) {
  return [PERSON_TOKEN, PASSWORD, ...server.state.tokens.keys()];
}

async function loggedIn(options = {}) {
  const setup = setupContext(options);
  setup.ctx.io = scriptedIo({ hidden: [PERSON_TOKEN] });
  assert.equal(await run(setup.ctx, 'login', 'https://planer.test'), 0);
  return setup;
}

test('login: access hidden, checked with whoami, into the keychain; the settings hold no secret', async () => {
  const { ctx, keychain, server } = await loggedIn();

  assert.equal(keychain.get('planer.test', 'ada@example.test'), PERSON_TOKEN);
  assert.equal(ctx.io.hiddenAsked.length, 1);
  const settings = JSON.parse(readFileSync(join(ctx.settingsDir, 'config.json'), 'utf8'));
  assert.equal(settings.current, 'planer.test');
  assert.equal(settings.hosts['planer.test'].mcpUrl, 'https://api.planer.test/mcp');
  assert.equal(statSync(join(ctx.settingsDir, 'config.json')).mode & 0o077, 0);
  for (const text of filesUnder(ctx.settingsDir)) {
    for (const secret of allSecrets(server)) {
      assert.ok(!text.includes(secret));
    }
  }
  // A newer build on the Planer is mentioned.
  assert.ok(ctx.io.output.some((line) => /neuere Version/.test(line)));
});

test('login: an unknown access and the access of an agent are refused, nothing is stored', async () => {
  const { ctx, keychain } = setupContext();
  ctx.io = scriptedIo({ hidden: ['9|wrong'] });
  assert.equal(await run(ctx, 'login', 'planer.test'), 1);
  assert.match(ctx.io.output.join('\n'), /kennt diesen Zugang nicht/);
  assert.equal(keychain.entries.size, 0);
  assert.ok(!ctx.io.output.join('\n').includes('9|wrong'));

  const server = planerServer();
  server.state.tokens.set('8|agent', { id: '21', name: 'Bob', email: 'bob@agent.invalid', is_agent: true });
  const agentLogin = setupContext({ server });
  agentLogin.ctx.io = scriptedIo({ hidden: ['8|agent'] });
  assert.equal(await run(agentLogin.ctx, 'login', 'planer.test'), 1);
  assert.match(agentLogin.ctx.io.output.join('\n'), /Zugang des Agenten Bob/);
});

test('login: only https, except for local addresses', async () => {
  const { ctx } = setupContext();
  assert.equal(await run(ctx, 'login', 'http://planer.example.com'), 1);
  assert.match(ctx.io.output.join('\n'), /Nur https/);
});

test('setup: makes the agent\'s access with the password, straight into the keychain, never shown', async () => {
  const { ctx, keychain, server, work } = await loggedIn();
  ctx.io = scriptedIo({ hidden: [PASSWORD], lines: [''] });

  assert.equal(await run(ctx, 'agent', 'setup', 'bob'), 0);

  const made = server.state.calls.find((call) => call.name === 'create_agent_token');
  assert.equal(made.args.name, 'cli-olivers-mac');
  const secret = keychain.get('planer.test', 'bob@agent.invalid');
  assert.match(secret, /agent-secret-1/);
  const output = ctx.io.output.join('\n');
  assert.ok(!output.includes(secret) && !output.includes(PASSWORD));
  const settings = JSON.parse(readFileSync(join(ctx.settingsDir, 'config.json'), 'utf8'));
  assert.deepEqual(settings.hosts['planer.test'].agents.bob, { identifier: 'bob@agent.invalid', dir: work, tokenId: '31' });
  for (const text of filesUnder(ctx.settingsDir)) {
    for (const value of allSecrets(server)) {
      assert.ok(!text.includes(value));
    }
  }
});

test('setup: repeated, a valid access stays; --new-token replaces it and revokes the old one', async () => {
  const { ctx, server, keychain } = await loggedIn();
  ctx.io = scriptedIo({ hidden: [PASSWORD] });
  await run(ctx, 'agent', 'setup', 'bob');

  ctx.io = scriptedIo();
  assert.equal(await run(ctx, 'agent', 'setup', 'bob'), 0);
  assert.equal(server.state.made, 1);
  assert.equal(ctx.io.hiddenAsked.length, 0);
  assert.match(ctx.io.output.join('\n'), /gilt noch, er bleibt/);

  ctx.io = scriptedIo({ hidden: [PASSWORD] });
  assert.equal(await run(ctx, 'agent', 'setup', 'bob', '--new-token'), 0);
  assert.equal(server.state.made, 2);
  assert.deepEqual(server.state.revoked, ['31']);
  assert.match(keychain.get('planer.test', 'bob@agent.invalid'), /agent-secret-2/);
});

test('login and setup: every hidden input is answered at once and the result follows; no secret in the output', async () => {
  const setup = setupContext();
  setup.ctx.env.LANG = 'de_CH.UTF-8';
  setup.ctx.io = scriptedIo({ hidden: [PERSON_TOKEN] });
  assert.equal(await run(setup.ctx, 'login', 'https://planer.test'), 0);
  const login = setup.ctx.io.output.filter((line) => !line.startsWith('Hinweis'));
  assert.deepEqual(login.slice(0, 2), ['✓ Zugang erhalten, prüfe beim Planer …', '✓ Zugang gültig: angemeldet als Ada Admin.']);

  setup.ctx.io = scriptedIo({ hidden: [PASSWORD] });
  assert.equal(await run(setup.ctx, 'agent', 'setup', 'bob'), 0);
  const said = setup.ctx.io.output.join('\n');
  const order = [/Passwort erhalten, erzeuge den Zugang für Bob/, /Zugang für Bob erzeugt .* gespeichert/, /Arbeitsordner gemerkt/, /Bob ist eingerichtet/].map((pattern) => said.search(pattern));
  assert.ok(order.every((at, index) => at >= 0 && (index === 0 || at > order[index - 1])), said);

  for (const text of [...login, said]) {
    for (const secret of allSecrets(setup.server)) {
      assert.ok(!text.includes(secret));
    }
  }

  // Without UTF-8 in the locale: plain words instead of the symbols.
  const plain = setupContext();
  plain.ctx.env.LANG = 'C';
  plain.ctx.io = scriptedIo({ hidden: ['wrong'] });
  assert.equal(await run(plain.ctx, 'login', 'https://planer.test'), 1);
  const lines = plain.ctx.io.output.filter((line) => !line.startsWith('Hinweis'));
  assert.match(lines[0], /^ok Zugang erhalten/);
  assert.match(lines.at(-1), /^Fehler: Der Planer kennt diesen Zugang nicht/);
});

test('setup: a 403 is "no permission" with the reason of the server, a 401 is an access that no longer counts', async () => {
  const forbidden = await loggedIn({ server: planerServer({ refuse: { status: 403, body: { message: 'This token cannot be used for the MCP server.' } } }) });
  forbidden.ctx.io = scriptedIo();
  assert.equal(await run(forbidden.ctx, 'agent', 'setup', 'bob'), 1);
  const said = forbidden.ctx.io.output.join('\n');
  assert.match(said, /Keine Berechtigung: This token cannot be used for the MCP server\./);
  assert.doesNotMatch(said, /gilt nicht mehr|ungültig/);

  const bare = await loggedIn({ server: planerServer({ refuse: { status: 403 } }) });
  bare.ctx.io = scriptedIo();
  assert.equal(await run(bare.ctx, 'agent', 'setup', 'bob'), 1);
  assert.match(bare.ctx.io.output.join('\n'), /Keine Berechtigung \(HTTP 403\)/);

  const expired = await loggedIn({ server: planerServer({ refuse: { status: 401 } }) });
  expired.ctx.io = scriptedIo();
  assert.equal(await run(expired.ctx, 'agent', 'setup', 'bob'), 1);
  assert.match(expired.ctx.io.output.join('\n'), /gilt nicht mehr/);
});

test('setup: wrong password, missing right, unknown and deactivated agent', async () => {
  const wrong = await loggedIn();
  wrong.ctx.io = scriptedIo({ hidden: ['nope'] });
  assert.equal(await run(wrong.ctx, 'agent', 'setup', 'bob'), 1);
  assert.match(wrong.ctx.io.output.join('\n'), /password is wrong/);
  assert.equal(wrong.keychain.get('planer.test', 'bob@agent.invalid'), null);

  const noRight = await loggedIn({ server: planerServer({ right: false }) });
  noRight.ctx.io = scriptedIo();
  assert.equal(await run(noRight.ctx, 'agent', 'setup', 'bob'), 1);
  assert.match(noRight.ctx.io.output.join('\n'), /Recht «Agenten verwalten» \(agents\.manage\)/);

  const { ctx } = await loggedIn();
  ctx.io = scriptedIo();
  assert.equal(await run(ctx, 'agent', 'setup', 'nobody'), 1);
  assert.match(ctx.io.output.join('\n'), /Kein Agent mit der Kennung «nobody»/);
  ctx.io = scriptedIo();
  assert.equal(await run(ctx, 'agent', 'setup', 'old'), 1);
  assert.match(ctx.io.output.join('\n'), /deaktiviert/);
});

test('start: access only in the environment of the child, foreign accesses removed, nothing secret in the arguments', async () => {
  const { ctx, spawned, server } = await loggedIn();
  ctx.io = scriptedIo({ hidden: [PASSWORD] });
  await run(ctx, 'agent', 'setup', 'bob');
  ctx.io = scriptedIo({ confirms: [true] });

  assert.equal(await run(ctx, 'agent', 'bob', '--model', 'opus'), 0);

  const [call] = spawned;
  assert.equal(call.command, 'claude');
  const secret = call.options.env.MOLLOPLANER_TOKEN;
  assert.match(secret, /agent-secret-1/);
  assert.equal(call.options.env.MOLLOPLANER_STUARD_TOKEN, undefined);
  assert.equal(call.options.env.MOLLOPLANER_MCP_URL, 'https://api.planer.test/mcp');
  for (const arg of call.args) {
    for (const value of allSecrets(server)) {
      assert.ok(!arg.includes(value), 'a secret in an argument');
    }
  }
  assert.deepEqual(call.args.slice(call.args.indexOf('--model'), call.args.indexOf('--model') + 4), ['--model', 'opus', '--name', 'Bob (Coder)']);
  const system = call.args[call.args.indexOf('--append-system-prompt') + 1];
  assert.ok(system.indexOf('Arbeite sauber.') < system.indexOf('Du baust die Web-App.'), 'shared rules before the persona');
  assert.deepEqual(call.args.slice(-2), ['--', 'Bob, weiter.']);
  const mcp = JSON.parse(call.args[call.args.indexOf('--mcp-config') + 1]);
  assert.deepEqual(mcp.mcpServers['mollo-planer'], { type: 'http', url: 'https://api.planer.test/mcp', headers: { Authorization: 'Bearer ${MOLLOPLANER_TOKEN}' } });
});

test('start: asks once to trust the Planer and remembers it; refused, nothing starts', async () => {
  const { ctx, spawned } = await loggedIn();
  ctx.io = scriptedIo({ hidden: [PASSWORD] });
  await run(ctx, 'agent', 'setup', 'bob');

  ctx.io = scriptedIo({ confirms: [false] });
  assert.equal(await run(ctx, 'agent', 'bob'), 1);
  assert.equal(spawned.length, 0);

  ctx.io = scriptedIo({ confirms: [true] });
  assert.equal(await run(ctx, 'agent', 'bob'), 0);
  ctx.io = scriptedIo();
  assert.equal(await run(ctx, 'agent', 'bob'), 0);
  assert.equal(spawned.length, 2);
  assert.equal(spawned[0].args[spawned[0].args.indexOf('--model') + 1], 'sonnet');
});

test('start: the menu asks agent, folder, model; equal names get the identifier', async () => {
  const { ctx, spawned, work } = await loggedIn();
  ctx.io = scriptedIo({ hidden: [PASSWORD] });
  await run(ctx, 'agent', 'setup', 'bob-2');
  let labels;
  ctx.io = scriptedIo({ confirms: [true], lines: [work] });
  ctx.io.choose = async (title, items) => {
    if (title === 'Agent:') {
      labels = items;
      return 1;
    }
    return items.indexOf('haiku');
  };

  assert.equal(await run(ctx, 'agent'), 0);
  assert.deepEqual(labels, ['Bob (Coder) · bob', 'Bob (Coder) · bob-2', 'Kim']);
  assert.equal(spawned[0].args[spawned[0].args.indexOf('--model') + 1], 'haiku');
  assert.equal(spawned[0].options.cwd, work);
});

test('start: not set up, unknown tool, Planer not reachable', async () => {
  const { ctx } = await loggedIn();
  ctx.io = scriptedIo();
  assert.equal(await run(ctx, 'agent', 'bob'), 1);
  assert.match(ctx.io.output.join('\n'), /Zuerst: mollo-planer agent setup bob/);

  ctx.io = scriptedIo();
  assert.equal(await run(ctx, 'agent', 'kim'), 1);
  assert.match(ctx.io.output.join('\n'), /nur Claude Code/);

  const offline = setupContext({ server: planerServer({ online: false }), keychain: ctx.keychain() });
  offline.ctx.settingsDir = ctx.settingsDir;
  offline.ctx.io = scriptedIo();
  assert.notEqual(await run(offline.ctx, 'agent', 'bob'), 0);
  assert.match(offline.ctx.io.output.join('\n'), /Keine Verbindung/);
});

test('start: a .mcp.json of the folder for the same Planer is used, not doubled; its variable gets the access', () => {
  const dir = mkdtempSync(join(tmpdir(), 'mollo-planer-repo-'));
  writeFileSync(join(dir, '.mcp.json'), JSON.stringify({ mcpServers: {
    'laravel-boost': { command: 'php', args: ['artisan', 'boost:mcp'] },
    'mollo-planer': { type: 'http', url: '${MOLLOPLANER_MCP_URL}', headers: { Authorization: 'Bearer ${MOLLOPLANER_BOB_TOKEN}' } },
  } }));
  const planer = { url: 'https://planer.test', host: 'planer.test', mcpUrl: 'https://api.planer.test/mcp' };
  const agent = { name: 'Bob', identifier: 'bob@agent.invalid', roleLabel: 'Coder', instructions: 'x', startPrompt: '' };

  const call = launch({ agent, sharedRules: '', planer, token: 'T', model: 'sonnet', dir, remoteControl: true, env: { MOLLOPLANER_BOB_TOKEN: 'old' } });
  assert.ok(!call.args.includes('--mcp-config'));
  assert.equal(call.env.MOLLOPLANER_BOB_TOKEN, 'T');
  assert.deepEqual(call.connector, { source: 'repo', name: 'mollo-planer' });
  assert.deepEqual(call.args.slice(0, 2), ['--remote-control', 'Bob (Coder)']);

  // Another Planer under the same name: our own entry, under another name.
  writeFileSync(join(dir, '.mcp.json'), JSON.stringify({ mcpServers: { 'mollo-planer': { type: 'http', url: 'https://api.other.test/mcp' } } }));
  assert.equal(repoPlanerServer(dir, planer.mcpUrl, {}).match, null);
  const own = launch({ agent, sharedRules: '', planer, token: 'T', model: 'sonnet', dir, remoteControl: false, env: {} });
  assert.deepEqual(Object.keys(JSON.parse(own.args[1]).mcpServers), ['mollo-planer-planer-test']);
});

test('keychain: the secret goes through stdin, never in the arguments; no keychain tool means a clear stop', () => {
  const calls = [];
  let stored = 'from-keychain';
  const fake = (command, args, input) => {
    calls.push({ command, args, input });
    if (args[0] === '-i') {
      stored = /-w "(.*)"\n$/.exec(input)[1];
    }
    return { missing: false, status: 0, stdout: `${stored}\n`, stderr: '' };
  };

  const mac = systemKeychain({ platform: 'darwin', run: fake });
  mac.set('planer.test', 'bob@agent.invalid', 's3cret');
  assert.equal(mac.get('planer.test', 'bob@agent.invalid'), 's3cret');
  const linux = systemKeychain({ platform: 'linux', run: fake });
  linux.set('planer.test', 'bob@agent.invalid', 's3cret');

  for (const call of calls) {
    assert.ok(!call.args.some((arg) => arg.includes('s3cret')));
  }
  // macOS: `security -i` takes the command from stdin; a `-w` without value would ask on the terminal instead.
  assert.deepEqual(calls[0].args, ['-i']);
  assert.match(calls[0].input, /^add-generic-password -U -a "bob@agent\.invalid" -s "mollo-planer\/planer\.test\/bob@agent\.invalid" .* -w "s3cret"\n$/);
  assert.equal(calls[3].input, 's3cret');
  assert.equal(quoteForSecurity('a"b\\c d'), '"a\\"b\\\\c d"');
  assert.throws(() => quoteForSecurity('two\nlines'), KeychainError);

  // The interactive mode answers 0 even if the entry was not written: a mismatch is an error, without the secret.
  const lying = systemKeychain({ platform: 'darwin', run: () => ({ missing: false, status: 0, stdout: 'something-else\n', stderr: '' }) });
  assert.throws(() => lying.set('planer.test', 'x', 'never-shown'), (error) => error instanceof KeychainError && !error.message.includes('never-shown'));

  const missing = systemKeychain({ platform: 'linux', run: () => ({ missing: true }) });
  assert.throws(() => missing.get('planer.test', 'x'), (error) => error instanceof KeychainError && /secret-tool.*nie in einer Datei/s.test(error.message));
  assert.throws(() => systemKeychain({ platform: 'win32' }), /Windows/);
});

test('alias: never twice, never over an existing agent', () => {
  assert.equal(existingAgent(`export A=1\n${ALIAS_LINE}\n`), 'ours');
  assert.equal(existingAgent('agent() {\n  echo\n}\n'), 'other');
  assert.equal(existingAgent("alias agent='x'\n"), 'other');
  assert.equal(existingAgent('# agent-bob() is something else\nagent-bob() { :; }\n'), null);
});

test('alias: asks, keeps a copy, adds the line once', async () => {
  const { ctx, home } = setupContext();
  writeFileSync(join(home, '.zshrc'), 'export A=1');
  ctx.io = scriptedIo({ confirms: [true] });
  assert.equal(await run(ctx, 'agent', '--alias'), 0);
  assert.ok(readFileSync(join(home, '.zshrc'), 'utf8').endsWith(`export A=1\n\n# mollo-planer: Agenten starten\n${ALIAS_LINE}\n`));
  assert.ok(readdirSync(home).some((name) => name.startsWith('.zshrc.mollo-planer-')));

  ctx.io = scriptedIo({ confirms: [true] });
  assert.equal(await run(ctx, 'agent', '--alias'), 0);
  assert.equal(readFileSync(join(home, '.zshrc'), 'utf8').split(ALIAS_LINE).length, 2);
});

test('settings: XDG_CONFIG_HOME, else ~/.config', () => {
  assert.equal(settingsDir({ HOME: '/home/a', XDG_CONFIG_HOME: '/x/conf' }), '/x/conf/mollo-planer');
  assert.equal(settingsDir({ HOME: '/home/a' }), '/home/a/.config/mollo-planer');
});
