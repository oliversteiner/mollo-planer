/**
 * «Store this token in your keychain» (Auftrag 145): the commands per system that put a token of an agent into a store
 * of the system and from there into an environment variable. The token is never part of a command, so it never reaches
 * the shell history. The commands are not translated.
 */
import { defaultAccessName } from './agent-access'

/** Help anchor of the guide. No «done» event: what the guide describes happens outside of the app. */
export const HELP_STORE_TOKEN = 'agent.storeToken'

export const TOKEN_STORE_SYSTEMS = ['macos', 'linux-desktop', 'linux-terminal'] as const
export type TokenStoreSystem = typeof TOKEN_STORE_SYSTEMS[number]

const VARIABLE = /^[A-Z_][A-Z0-9_]*$/

/**
 * The name of the environment variable in the commands: the name of the access when it is a plain variable name, else
 * the suggested one, which skips the names of other accesses so that the command does not replace their entry in the
 * keychain. Nothing a person typed goes into a command without this check.
 */
export function tokenVariableName(accessName: string, agentName: string, existingNames: readonly string[] = []): string {
  return VARIABLE.test(accessName) ? accessName : defaultAccessName(agentName, existingNames)
}

/** The tab chosen for the system of the browser; none on Windows, which has no command of its own yet (Auftrag 153). */
export function tokenStoreSystem(userAgent: string): TokenStoreSystem | null {
  if (/Mac|iPhone|iPad/.test(userAgent)) {
    return 'macos'
  }

  return /Windows/.test(userAgent) ? null : 'linux-desktop'
}

export interface TokenStoreStep {
  /** Key of the sentence under `agents.tokenStore.steps`. */
  key: string
  commands: string[]
}

export function tokenStoreSteps(system: TokenStoreSystem, name: string): TokenStoreStep[] {
  switch (system) {
    case 'macos':
      return [
        { key: 'macStore', commands: [`security add-generic-password -U -a "$USER" -s ${name} -w`] },
        { key: 'load', commands: [`export ${name}="$(security find-generic-password -a "$USER" -s ${name} -w)"`] }
      ]
    case 'linux-desktop':
      return [
        { key: 'desktopInstall', commands: ['sudo apt install libsecret-tools', 'sudo dnf install libsecret'] },
        { key: 'desktopStore', commands: [`secret-tool store --label=${name} service ${name} account "$USER"`] },
        { key: 'load', commands: [`export ${name}="$(secret-tool lookup service ${name} account "$USER")"`] }
      ]
    case 'linux-terminal':
      return [
        { key: 'passInstall', commands: ['sudo apt install pass gnupg'] },
        { key: 'passInit', commands: ['export GPG_TTY=$(tty)', 'gpg --full-generate-key', 'pass init "you@example.com"'] },
        { key: 'passStore', commands: [`pass insert ${name}`] },
        { key: 'loadPass', commands: [`export ${name}="$(pass show ${name})"`] }
      ]
  }
}

/** Says whether the variable is filled, without showing the token. */
export function tokenCheckCommand(name: string): string {
  return `test -n "$${name}" && echo "${name} is set"`
}
