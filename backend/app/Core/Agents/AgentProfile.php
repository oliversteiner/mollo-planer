<?php

namespace App\Core\Agents;

use App\Models\User;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * The persona of an agent account (Auftrag 76): role, instructions, default model, tool and opening line. A copy of a
 * template; template_id only tells where it came from.
 *
 * @property int $id
 * @property int $user_id
 * @property int|null $template_id
 * @property Carbon|null $template_copied_at
 * @property string|null $role_label
 * @property array<string, mixed>|null $instructions
 * @property string $default_model
 * @property string $tool
 * @property string|null $start_prompt
 */
#[Fillable(['role_label', 'instructions', 'default_model', 'tool', 'start_prompt'])]
class AgentProfile extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'instructions' => 'array',
            'template_copied_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<AgentTemplate, $this>
     */
    public function template(): BelongsTo
    {
        return $this->belongsTo(AgentTemplate::class, 'template_id');
    }
}
