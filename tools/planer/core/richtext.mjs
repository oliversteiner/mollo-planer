/**
 * Beschreibungen als Markdown (planer-abgleich §9). Der Parser liegt beim Build des Handbuchs, das nicht von diesem
 * Werkzeug abhängen soll (Auftrag 157); im Paket der CLI steht er an dieser Stelle selbst (frontend/scripts/cli-pack.mjs).
 */
export { canonicalDescription, canonicalMarkdown, forbiddenMarkdown, parseDescription } from '../../../frontend/scripts/manual/markdown.mjs';
