/**
 * Finding a Planer from its address and talking to its MCP server (Auftrag 79).
 *
 * `mollo-planer login https://planer.example.com`: the frontend serves `cli/version.json` (written by the build next to
 * the package of this tool) with the address of the MCP server and the version. An address without that file is taken
 * as the address of the API itself (`<url>/mcp`).
 */
import { McpClient, RemoteError } from '../planer-remote.mjs';

export function normalizeUrl(input) {
  let text = String(input ?? '').trim();
  if (!text) {
    throw new RemoteError('Adresse des Planers fehlt, zum Beispiel: mollo-planer login https://planer.example.com', { exit: 1 });
  }
  if (!/^https?:\/\//i.test(text)) {
    text = `https://${text}`;
  }
  let url;
  try {
    url = new URL(text);
  } catch {
    throw new RemoteError(`Keine gültige Adresse: ${input}`, { exit: 1 });
  }
  if (url.protocol !== 'https:' && !['localhost', '127.0.0.1'].includes(url.hostname) && !url.hostname.endsWith('.test')) {
    throw new RemoteError('Nur https: ein Zugang geht nie unverschlüsselt über das Netz.', { exit: 1 });
  }
  return `${url.origin}${url.pathname.replace(/\/+$/, '')}`;
}

/** { url, host, mcpUrl, apiUrl, version, build } of a Planer; version and build are null without cli/version.json. */
export async function discoverPlaner(input, { fetch = globalThis.fetch } = {}) {
  const url = normalizeUrl(input);
  const host = new URL(url).host;
  let info = null;
  try {
    const response = await fetch(`${url}/cli/version.json`, { signal: AbortSignal.timeout(15_000) });
    if (response.ok) {
      info = await response.json();
    }
  } catch (error) {
    if (error?.name === 'TimeoutError' || error?.cause?.code) {
      throw new RemoteError(`Keine Verbindung zu ${url}: ${error?.cause?.code ?? 'Zeitüberschreitung'}.`, { kind: 'network' });
    }
    info = null;
  }
  const mcpUrl = typeof info?.mcpUrl === 'string' && /^https?:\/\//.test(info.mcpUrl) ? info.mcpUrl.replace(/\/+$/, '') : `${url}/mcp`;
  return {
    url,
    host,
    mcpUrl,
    apiUrl: mcpUrl.replace(/\/mcp$/, ''),
    version: info?.version ?? null,
    build: info?.build ?? null,
  };
}

/** A client of the MCP server with one access. The access never appears in an error. */
export function clientFor(planer, token, { fetch = globalThis.fetch } = {}) {
  return new McpClient({ url: planer.apiUrl, token, fetch });
}

/** The account of an access (whoami), or null when the access is not valid (any more). */
export async function whoAmI(planer, token, options) {
  try {
    return await clientFor(planer, token, options).call('whoami', {});
  } catch (error) {
    if (error instanceof RemoteError && error.kind === 'auth') {
      return null;
    }
    throw error;
  }
}
