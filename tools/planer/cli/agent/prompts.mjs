/**
 * Questions on the terminal: a line, a hidden line (access, password: nothing is echoed) and a numbered menu.
 * The commands get an `io` object, so tests answer with a script instead of a terminal.
 */
import { createInterface } from 'node:readline';

/** Reads one line from stdin without echo when stdin is a terminal; from a pipe it reads a plain line. */
function readHidden(question, { stdin = process.stdin, stderr = process.stderr } = {}) {
  stderr.write(question);
  if (!stdin.isTTY) {
    return readLine('', { stdin, stderr });
  }
  return new Promise((resolve, reject) => {
    let value = '';
    stdin.setRawMode(true);
    stdin.resume();
    stdin.setEncoding('utf8');
    const finish = (error) => {
      stdin.setRawMode(false);
      stdin.pause();
      stdin.removeListener('data', onData);
      stderr.write('\n');
      if (error) {
        reject(error);
      } else {
        resolve(value);
      }
    };
    function onData(chunk) {
      for (const char of chunk) {
        if (char === '\r' || char === '\n') {
          finish();
          return;
        }
        if (char === '\u0003') {
          finish(new Error('Abgebrochen.'));
          return;
        }
        if (char === '\u007f' || char === '\b') {
          value = value.slice(0, -1);
        } else if (char >= ' ') {
          value += char;
        }
      }
    }
    stdin.on('data', onData);
  });
}

function readLine(question, { stdin = process.stdin, stderr = process.stderr } = {}) {
  return new Promise((resolve) => {
    const rl = createInterface({ input: stdin, terminal: false });
    let answered = false;
    stderr.write(question);
    // 'line' also comes for the last line without a line break, when the input ends (a pipe, a file).
    rl.once('line', (answer) => {
      answered = true;
      rl.close();
      resolve(answer.trim());
    });
    rl.on('close', () => {
      if (!answered) {
        resolve('');
      }
    });
  });
}

/** The terminal of this process. */
export function terminalIo() {
  return {
    out: (line) => console.log(line),
    err: (line) => console.error(line),
    interactive: Boolean(process.stdin.isTTY),
    ask: async (question, fallback = '') => (await readLine(fallback ? `${question} [${fallback}]: ` : `${question}: `)) || fallback,
    askHidden: (question) => readHidden(`${question}: `),
    async choose(title, labels, fallback = 1) {
      console.error(title);
      labels.forEach((label, index) => console.error(`  ${index + 1}) ${label}`));
      const answer = (await readLine(`Nummer [${fallback}]: `)) || String(fallback);
      const number = Number(answer);
      if (!Number.isInteger(number) || number < 1 || number > labels.length) {
        throw new Error('Abgebrochen.');
      }
      return number - 1;
    },
    async confirm(question) {
      return /^(j|ja|y|yes)$/i.test(await readLine(`${question} [j/N]: `));
    },
  };
}
