<?php

namespace App\Core\Agents;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/** Instructions of an agent, a template or the shared rules (AgentInstructions): the error is on the field. */
class AgentInstructionsRule implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $error = AgentInstructions::check($value);

        if ($error !== null) {
            [$key, $parameters] = $error;
            $fail('richtext.'.$key)->translate($parameters);
        }
    }
}
