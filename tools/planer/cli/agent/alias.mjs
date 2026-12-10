/**
 * `mollo-planer agent --alias` (Auftrag 79 C): the short command `agent` in the shell's configuration (zsh, bash).
 * Asks first, keeps a copy of the file, never adds the line twice and never replaces an existing `agent` (an alias or a
 * function of the same name stays; the command says so).
 */
import { appendFileSync, copyFileSync, existsSync, readFileSync, writeFileSync } from 'node:fs';
import { basename, join } from 'node:path';

export const ALIAS_LINE = "alias agent='mollo-planer agent'";

const FILES = { zsh: '.zshrc', bash: '.bashrc' };

/** The configuration file of the user's shell, or null for another shell. */
export function shellFile(env) {
  const shell = basename(env.SHELL ?? '');
  return FILES[shell] ? join(env.HOME, FILES[shell]) : null;
}

/** Is `agent` already defined in the text (our line, another alias or a function)? */
export function existingAgent(text) {
  if (text.split('\n').some((line) => line.trim() === ALIAS_LINE)) {
    return 'ours';
  }
  if (/^\s*(alias\s+agent=|function\s+agent\b|agent\s*\(\s*\))/m.test(text)) {
    return 'other';
  }
  return null;
}

export async function installAlias(ctx) {
  const file = shellFile(ctx.env);
  if (!file) {
    ctx.io.err(`Unbekannte Shell (${ctx.env.SHELL ?? 'keine'}). Trag die Zeile selbst ein:\n  ${ALIAS_LINE}`);
    return 1;
  }
  const text = existsSync(file) ? readFileSync(file, 'utf8') : '';
  const found = existingAgent(text);
  if (found === 'ours') {
    ctx.io.out(`Der Kurzbefehl steht schon in ${file}.`);
    return 0;
  }
  if (found === 'other') {
    ctx.io.err(`In ${file} gibt es schon einen Befehl «agent». mollo-planer ändert ihn nicht. Ersetze ihn selbst durch:\n  ${ALIAS_LINE}`);
    return 1;
  }
  if (!ctx.io.interactive || !(await ctx.io.confirm(`Kurzbefehl «agent» in ${file} eintragen?`))) {
    ctx.io.out('Nichts geändert.');
    return 0;
  }
  if (existsSync(file)) {
    const copy = `${file}.mollo-planer-${ctx.now().toISOString().replace(/[:.]/g, '-')}.bak`;
    copyFileSync(file, copy);
    ctx.io.out(`Sicherung: ${copy}`);
    appendFileSync(file, `${text.endsWith('\n') || text === '' ? '' : '\n'}\n# mollo-planer: Agenten starten\n${ALIAS_LINE}\n`);
  } else {
    writeFileSync(file, `# mollo-planer: Agenten starten\n${ALIAS_LINE}\n`);
  }
  ctx.io.out(`Eingetragen. Neues Terminal öffnen oder: source ${file}`);
  return 0;
}
