<?php

namespace App\Core\Admin;

/** One line of app:doctor. The message never holds a secret, a path of the server or the text of an exception. */
final class Check
{
    public function __construct(
        public readonly string $key,
        public readonly CheckStatus $status,
        public readonly string $message,
    ) {}

    /** @param  array<string, string|int>  $values */
    public static function of(string $key, CheckStatus $status, string $text, array $values = []): self
    {
        return new self($key, $status, __('admin.'.$text, $values));
    }
}
