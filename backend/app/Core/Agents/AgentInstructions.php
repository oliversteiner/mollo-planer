<?php

namespace App\Core\Agents;

use App\Planer\RichText\MarkdownToTiptap;
use App\Planer\RichText\Mode;
use App\Planer\RichText\Profile;
use App\Planer\RichText\TiptapToMarkdown;
use App\Support\RichTextDocument;

/**
 * Instructions of agents, templates and the shared rules (Auftrag 76, docs/ux-agenten.md A2): stored as a TipTap document
 * in the profile of the documents (headings, code blocks, lists, tables), written with the editor of the documents, at
 * most 20 000 characters of text. The CLI gets them as Markdown.
 */
final class AgentInstructions
{
    public const MAX_TEXT_LENGTH = 20000;

    /**
     * Null when the document is fine (or null), otherwise [key in lang/richtext.php, parameters].
     *
     * @return array{0: string, 1: array<string, int|string>}|null
     */
    public static function check(mixed $document): ?array
    {
        if ($document === null) {
            return null;
        }

        $error = RichTextDocument::validate($document, Profile::Document);

        if ($error !== null) {
            return $error;
        }

        if (mb_strlen(self::plainText($document)) > self::MAX_TEXT_LENGTH) {
            return ['too_long', ['max' => self::MAX_TEXT_LENGTH]];
        }

        return null;
    }

    /**
     * A valid document ready to store: empty becomes null.
     *
     * @param  array<string, mixed>|null  $document
     * @return array<string, mixed>|null
     */
    public static function normalize(?array $document): ?array
    {
        return RichTextDocument::normalize($document);
    }

    /**
     * @param  array<string, mixed>|null  $document
     */
    public static function toMarkdown(?array $document): string
    {
        return $document === null ? '' : TiptapToMarkdown::convert($document, Profile::Document);
    }

    /**
     * The document of shipped Markdown (lang/{de,en}/agents.php).
     *
     * @return array<string, mixed>|null
     */
    public static function fromMarkdown(string $markdown): ?array
    {
        return trim($markdown) === '' ? null : MarkdownToTiptap::convert($markdown, Mode::Strict, Profile::Document)->doc;
    }

    /**
     * @param  array<string, mixed>  $node
     */
    private static function plainText(array $node): string
    {
        $text = is_string($node['text'] ?? null) ? $node['text'] : '';

        foreach (is_array($node['content'] ?? null) ? $node['content'] : [] as $child) {
            if (is_array($child)) {
                $text .= self::plainText($child);
            }
        }

        return $text;
    }
}
