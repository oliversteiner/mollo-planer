<?php

namespace App\GraphQL\Scalars;

use App\Core\LocaleCode as Code;
use App\Core\Locales;
use GraphQL\Error\Error;
use GraphQL\Error\SerializationError;
use GraphQL\Language\AST\EnumValueNode;
use GraphQL\Language\AST\Node;
use GraphQL\Language\AST\StringValueNode;
use GraphQL\Type\Definition\ScalarType;
use GraphQL\Utils\Utils;

/**
 * The code of a language of config/locales.json (Auftrag 164 F).
 *
 * The API writes codes in capitals, "DE" and "EN" ("pt-BR" would be "PT-BR"): until 164 F the type was an enum with these
 * names, and clients in use read exactly them. It reads any case, also without quotes (`locale: DE`), as the enum did.
 * Inside the app the code is always written as in the list ("de").
 *
 * The scalar knows the whole list. A field with fewer languages says so with a rule of its own (App\Rules\PlanLocale).
 */
class LocaleCode extends ScalarType
{
    /** A stored code that left the list is still shown, so that what carries it stays readable. */
    public function serialize(mixed $value): string
    {
        if ($value instanceof Code) {
            $value = $value->value;
        }

        if (! is_string($value) || $value === '') {
            throw new SerializationError('LocaleCode cannot represent '.Utils::printSafe($value).'.');
        }

        return strtoupper($value);
    }

    public function parseValue(mixed $value): string
    {
        if (is_string($value)) {
            foreach (app(Locales::class)->availableCodes() as $code) {
                if (strcasecmp($code, $value) === 0) {
                    return $code;
                }
            }
        }

        throw new Error('LocaleCode must be the code of a language of the app, for example "DE", not '.Utils::printSafe($value).'.');
    }

    /**
     * @param  array<string, mixed>|null  $variables
     */
    public function parseLiteral(Node $valueNode, ?array $variables = null): string
    {
        if ($valueNode instanceof StringValueNode || $valueNode instanceof EnumValueNode) {
            return $this->parseValue($valueNode->value);
        }

        throw new Error('LocaleCode must be the code of a language of the app, for example "DE".', $valueNode);
    }
}
