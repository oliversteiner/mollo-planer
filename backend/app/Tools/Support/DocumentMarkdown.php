<?php

namespace App\Tools\Support;

use App\Planer\RichText\InvalidMarkdown;
use App\Planer\RichText\Warning;
use App\Support\DocumentContent;
use App\Support\InvalidDocumentContent;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Markdown an AI client sends for a document (Auftrag 124 A): read strictly, as docs/dokumentenverwaltung.md §5 wants it.
 * What a document may not hold is an error that names every place with its line, never silently lost.
 */
final class DocumentMarkdown
{
    private const MAX_PLACES = 10;

    /**
     * @return array<string, mixed> The TipTap document, for contentJson
     *
     * @throws ValidationException
     */
    public static function toJson(string $markdown, string $parameter): array
    {
        try {
            return DocumentContent::jsonFromMarkdown($markdown);
        } catch (InvalidMarkdown $invalid) {
            $places = array_map(
                fn (Warning $error): string => "line {$error->line}: {$error->kind} (".Str::limit($error->excerpt, 60).')',
                array_slice($invalid->errors, 0, self::MAX_PLACES),
            );
            $more = count($invalid->errors) - count($places);

            throw ValidationException::withMessages([$parameter => 'Not allowed in a document, nothing was saved: '.implode('; ', $places).($more > 0 ? "; and {$more} more" : '').'.']);
        } catch (InvalidDocumentContent $invalid) {
            throw ValidationException::withMessages([$parameter => trans('richtext.'.$invalid->key, [...$invalid->parameters, 'attribute' => $parameter], 'en')]);
        }
    }
}
