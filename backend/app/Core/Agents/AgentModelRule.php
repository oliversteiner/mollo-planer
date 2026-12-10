<?php

namespace App\Core\Agents;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/** A model of the list in config/agents.php (sonnet, opus, haiku …); no free input (Auftrag 76 A). */
class AgentModelRule implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if ($value !== null && ! in_array($value, (array) config('agents.models'), true)) {
            $fail('validation.in')->translate();
        }
    }
}
