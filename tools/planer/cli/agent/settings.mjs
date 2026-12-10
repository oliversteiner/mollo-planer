/**
 * Local settings without secrets (Auftrag 79 A): which Planer, the person signed in there, the working folder and the
 * id of the access of each agent, trust and the default for Remote Control. In `$XDG_CONFIG_HOME/mollo-planer` (else
 * `~/.config/mollo-planer`), readable only by the user. Tokens never go here: they are in the keychain.
 */
import { chmodSync, existsSync, mkdirSync, readFileSync, renameSync, writeFileSync } from 'node:fs';
import { homedir } from 'node:os';
import { join } from 'node:path';

export function settingsDir(env = process.env) {
  const base = env.XDG_CONFIG_HOME && env.XDG_CONFIG_HOME.startsWith('/') ? env.XDG_CONFIG_HOME : join(env.HOME || homedir(), '.config');
  return join(base, 'mollo-planer');
}

/** Keys that must never be stored here, whatever a caller passes. */
const SECRET_KEYS = /token$|^password$|^secret$/i;

function withoutSecrets(value) {
  if (Array.isArray(value)) {
    return value.map(withoutSecrets);
  }
  if (value && typeof value === 'object') {
    return Object.fromEntries(Object.entries(value)
      .filter(([key]) => !SECRET_KEYS.test(key))
      .map(([key, inner]) => [key, withoutSecrets(inner)]));
  }
  return value;
}

export function loadSettings(dir) {
  const file = join(dir, 'config.json');
  if (!existsSync(file)) {
    return { current: null, hosts: {} };
  }
  try {
    const data = JSON.parse(readFileSync(file, 'utf8'));
    return { current: data.current ?? null, hosts: data.hosts ?? {}, ...data };
  } catch {
    throw new Error(`${file} ist keine gültige JSON-Datei. Datei prüfen oder löschen und neu anmelden.`);
  }
}

export function saveSettings(dir, settings) {
  mkdirSync(dir, { recursive: true, mode: 0o700 });
  const file = join(dir, 'config.json');
  const temporary = `${file}.${process.pid}.tmp`;
  writeFileSync(temporary, `${JSON.stringify(withoutSecrets(settings), null, 2)}\n`, { mode: 0o600 });
  renameSync(temporary, file);
  chmodSync(file, 0o600);
}

/** The settings of one Planer, created when missing. */
export function hostSettings(settings, host) {
  settings.hosts[host] ??= { agents: {} };
  settings.hosts[host].agents ??= {};
  return settings.hosts[host];
}
