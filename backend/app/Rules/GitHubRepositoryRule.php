<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * A GitHub repository as `owner/name`, e.g. "octocat/hello-world" (Auftrag 120). Only the form is checked; whether
 * the repository exists (or is public) is not. The owner is a user or organisation name (letters, digits, hyphens, at most
 * 39), the name has letters, digits, dots, hyphens and underscores (at most 100).
 */
class GitHubRepositoryRule implements ValidationRule
{
    public const MAX_LENGTH = 140;

    public const PATTERN = '/^[A-Za-z0-9](?:[A-Za-z0-9-]{0,38})\/(?!\.{1,2}$)[A-Za-z0-9._-]{1,100}$/';

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if ($value === null) {
            return;
        }

        if (! is_string($value) || strlen($value) > self::MAX_LENGTH || preg_match(self::PATTERN, $value) !== 1) {
            $fail('repository.invalid')->translate();
        }
    }
}
