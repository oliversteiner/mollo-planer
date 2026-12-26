import { describe, expect, it } from 'vitest'
import type { TOKEN_STORE_SYSTEMS } from '../../app/utils/token-store'
import { tokenCheckCommand, tokenStoreSteps, tokenStoreSystem, tokenVariableName } from '../../app/utils/token-store'

describe('token store guide (Auftrag 145)', () => {
  it('takes the name of the access only when it is a plain variable name', () => {
    expect(tokenVariableName('MOLLOPLANER_KIM_TOKEN', 'Kim')).toBe('MOLLOPLANER_KIM_TOKEN')
    expect(tokenVariableName('_A1', 'Kim')).toBe('_A1')

    for (const name of ['', 'Mein Laptop', 'kim_token', '1ABC', 'A-B', 'A;rm -rf /', 'A$(id)', 'A\nB', 'A"']) {
      expect(tokenVariableName(name, 'Kim')).toBe('MOLLOPLANER_KIM_TOKEN')
    }
  })

  it('does not fall back to the name of another access, whose keychain entry the command would replace', () => {
    expect(tokenVariableName('Mein Laptop', 'Kim', ['MOLLOPLANER_KIM_TOKEN'])).toBe('MOLLOPLANER_KIM_TOKEN_02')
  })

  it('chooses the tab from the system of the browser, WSL 2 on Windows', () => {
    expect(tokenStoreSystem('Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7)')).toBe('macos')
    expect(tokenStoreSystem('Mozilla/5.0 (X11; Linux x86_64)')).toBe('linux-desktop')
    expect(tokenStoreSystem('Mozilla/5.0 (Windows NT 10.0; Win64; x64)')).toBe('linux-terminal')
  })

  it('writes the commands of the order, character by character', () => {
    const commands = (system: typeof TOKEN_STORE_SYSTEMS[number]) => tokenStoreSteps(system, 'NAME').flatMap(step => step.commands)

    expect(commands('macos')).toEqual([
      'security add-generic-password -U -a "$USER" -s NAME -w',
      'export NAME="$(security find-generic-password -a "$USER" -s NAME -w)"'
    ])
    expect(commands('linux-desktop')).toEqual([
      'sudo apt install libsecret-tools',
      'sudo dnf install libsecret',
      'secret-tool store --label=NAME service NAME account "$USER"',
      'export NAME="$(secret-tool lookup service NAME account "$USER")"'
    ])
    expect(commands('linux-terminal')).toEqual([
      'sudo apt install pass gnupg',
      'export GPG_TTY=$(tty)',
      'gpg --full-generate-key',
      'pass init "you@example.com"',
      'pass insert NAME',
      'export NAME="$(pass show NAME)"'
    ])
    expect(tokenCheckCommand('NAME')).toBe('test -n "$NAME" && echo "NAME is set"')
  })
})
