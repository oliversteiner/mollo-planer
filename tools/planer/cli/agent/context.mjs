/**
 * The real surroundings of the agent commands: terminal, keychain, settings folder, network, Claude Code.
 */
import { spawn } from 'node:child_process';
import { existsSync, readFileSync } from 'node:fs';
import { hostname } from 'node:os';
import { fileURLToPath } from 'node:url';
import { systemKeychain } from './keychain.mjs';
import { terminalIo } from './prompts.mjs';
import { settingsDir } from './settings.mjs';

/**
 * Version of this tool: package.json, and the build of the Planer it came from (`build.json`, written when the build
 * of the Planer packs it; missing in a working copy).
 */
export function packageVersion() {
  const read = (name) => {
    const file = fileURLToPath(new URL(`../../${name}`, import.meta.url));
    return existsSync(file) ? JSON.parse(readFileSync(file, 'utf8')) : null;
  };
  const version = read('package.json')?.version ?? '0.0.0';
  const build = read('build.json');
  return { version, build: build?.build ?? null, label: build ? `mollo-planer ${version} (Build ${build.build})` : `mollo-planer ${version} (Arbeitskopie)` };
}

/** Starts a program in the terminal and resolves with its exit code. */
function run(command, args, { cwd, env }) {
  return new Promise((resolve) => {
    const child = spawn(command, args, { cwd, env, stdio: 'inherit' });
    child.on('error', (error) => {
      console.error(error.code === 'ENOENT' ? `«${command}» ist nicht installiert oder nicht im PATH (Claude Code: https://claude.com/claude-code).` : error.message);
      resolve(1);
    });
    child.on('exit', (code, signal) => resolve(code ?? (signal ? 1 : 0)));
  });
}

export function agentContext() {
  let keychain = null;
  return {
    io: terminalIo(),
    keychain: () => (keychain ??= systemKeychain()),
    settingsDir: settingsDir(),
    fetch: globalThis.fetch,
    env: process.env,
    cwd: process.cwd(),
    hostname,
    now: () => new Date(),
    spawn: run,
    build: packageVersion().build,
  };
}
