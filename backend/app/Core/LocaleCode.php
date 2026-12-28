<?php

namespace App\Core;

use InvalidArgumentException;
use Stringable;

/** The code of a language people may choose, checked against the list (Locales). */
final readonly class LocaleCode implements Stringable
{
    private function __construct(public string $value) {}

    public static function tryFrom(string $code): ?self
    {
        return app(Locales::class)->isAvailable($code) ? new self($code) : null;
    }

    /** @throws InvalidArgumentException when the list does not offer the language */
    public static function from(string $code): self
    {
        return self::tryFrom($code) ?? throw new InvalidArgumentException("\"{$code}\" is no language of config/locales.json.");
    }

    public static function default(): self
    {
        return new self(app(Locales::class)->default()->code);
    }

    public function __toString(): string
    {
        return $this->value;
    }
}
