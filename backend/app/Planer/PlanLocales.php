<?php

namespace App\Planer;

/**
 * The languages of a project, a template and the names of labels: those of the format planer-v2 (spec/planer-v2.schema.json).
 * Fewer than those of the interface (App\Core\Locales) and of the scalar LocaleCode of the API; App\Rules\PlanLocale keeps
 * the others out.
 */
final class PlanLocales
{
    public const array CODES = ['de', 'en'];

    public static function has(string $code): bool
    {
        return in_array($code, self::CODES, true);
    }
}
