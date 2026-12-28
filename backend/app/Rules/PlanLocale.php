<?php

namespace App\Rules;

use App\Planer\PlanLocales;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * A language the format planer-v2 knows (PlanLocales). The scalar LocaleCode accepts every language of the app; a project or
 * template in another one could not be exported.
 */
class PlanLocale implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if ($value !== null && ! (is_string($value) && PlanLocales::has($value))) {
            $fail('validation.in')->translate();
        }
    }
}
