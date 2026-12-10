/**
 * The keychain of the computer (Auftrag 79 A): macOS through `security`, Linux through `secret-tool` (Secret Service).
 * A secret never goes into the arguments of a process (they are visible in the process list): both tools read it from
 * stdin. There is no fallback into a file: without the tool the command stops and says what to install.
 *
 * The entry is named `mollo-planer/<host>/<identifier>` (the service), with the identifier as the account.
 */
import { spawnSync } from 'node:child_process';

/** The keychain is missing or refused; the message says what to do. */
export class KeychainError extends Error {}

/** The name of the entry for one account of one Planer. */
export function entryName(host, identifier) {
  return `mollo-planer/${host}/${identifier}`;
}

/** Runs a tool with the input on stdin; never with a secret in `args`. */
export function runTool(command, args, input) {
  const result = spawnSync(command, args, { input, encoding: 'utf8' });
  if (result.error?.code === 'ENOENT') {
    return { missing: true, status: null, stdout: '', stderr: '' };
  }
  return { missing: false, status: result.status, stdout: result.stdout ?? '', stderr: result.stderr ?? '' };
}

const MAC_NOT_FOUND = 44;

function macKeychain(run) {
  const check = (result) => {
    if (result.missing) {
      throw new KeychainError('Der Befehl «security» fehlt. Er gehört zu macOS; ohne ihn kann mollo-planer keinen Zugang speichern.');
    }
    return result;
  };

  return {
    kind: 'macOS-Schlüsselbund',
    set(host, identifier, secret) {
      // -w as the last option without a value: security asks for the secret twice and reads both from stdin.
      const result = check(run('security', ['add-generic-password', '-U', '-a', identifier, '-s', entryName(host, identifier), '-l', entryName(host, identifier), '-w'], `${secret}\n${secret}\n`));
      if (result.status !== 0) {
        throw new KeychainError(`Der Schlüsselbund hat den Zugang nicht gespeichert (security, Code ${result.status}).`);
      }
    },
    get(host, identifier) {
      const result = check(run('security', ['find-generic-password', '-a', identifier, '-s', entryName(host, identifier), '-w']));
      if (result.status === MAC_NOT_FOUND) {
        return null;
      }
      if (result.status !== 0) {
        throw new KeychainError(`Der Schlüsselbund gibt den Zugang nicht heraus (security, Code ${result.status}).`);
      }
      return result.stdout.replace(/\n$/, '') || null;
    },
    delete(host, identifier) {
      const result = check(run('security', ['delete-generic-password', '-a', identifier, '-s', entryName(host, identifier)]));
      return result.status === 0;
    },
  };
}

function linuxKeychain(run) {
  const check = (result) => {
    if (result.missing) {
      throw new KeychainError([
        'Der Befehl «secret-tool» fehlt (Secret Service). mollo-planer speichert Zugänge nur im Schlüsselbund, nie in einer Datei.',
        'Installieren, zum Beispiel: sudo apt install libsecret-tools (Debian, Ubuntu) oder sudo dnf install libsecret (Fedora).',
        'Danach muss ein Schlüsselbund laufen (GNOME Keyring oder KWallet).',
      ].join('\n'));
    }
    return result;
  };
  const attributes = (host, identifier) => ['service', entryName(host, identifier), 'account', identifier];

  return {
    kind: 'Secret Service',
    set(host, identifier, secret) {
      // secret-tool store reads the secret from stdin.
      const result = check(run('secret-tool', ['store', `--label=${entryName(host, identifier)}`, ...attributes(host, identifier)], secret));
      if (result.status !== 0) {
        throw new KeychainError(`Der Schlüsselbund hat den Zugang nicht gespeichert (secret-tool, Code ${result.status}). Läuft ein Schlüsselbund?`);
      }
    },
    get(host, identifier) {
      const result = check(run('secret-tool', ['lookup', ...attributes(host, identifier)]));
      if (result.status !== 0) {
        return null;
      }
      return result.stdout.replace(/\n$/, '') || null;
    },
    delete(host, identifier) {
      return check(run('secret-tool', ['clear', ...attributes(host, identifier)])).status === 0;
    },
  };
}

/** The keychain of this computer. `run` is replaceable (tests). */
export function systemKeychain({ platform = process.platform, run = runTool } = {}) {
  if (platform === 'darwin') {
    return macKeychain(run);
  }
  if (platform === 'linux') {
    return linuxKeychain(run);
  }
  throw new KeychainError('Unter Windows kann mollo-planer Zugänge noch nicht speichern. Es läuft auf macOS (Schlüsselbund) und Linux (Secret Service).');
}

/** A keychain in memory, for tests: the same interface as systemKeychain. */
export function memoryKeychain() {
  const entries = new Map();
  return {
    kind: 'Speicher',
    entries,
    set(host, identifier, secret) {
      entries.set(entryName(host, identifier), secret);
    },
    get(host, identifier) {
      return entries.get(entryName(host, identifier)) ?? null;
    },
    delete(host, identifier) {
      return entries.delete(entryName(host, identifier));
    },
  };
}
