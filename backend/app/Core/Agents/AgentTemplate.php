<?php

namespace App\Core\Agents;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A template of an agent (Auftrag 76): role, default model and instructions that a new agent gets as a copy. Built-in
 * ones have a key and can be reset to their shipped text (ShippedAgentTemplates); own ones have no key and can be
 * deleted, the agents made from them keep their copy.
 *
 * @property int $id
 * @property string|null $key
 * @property string $name
 * @property string|null $role_label
 * @property string $description
 * @property array<string, mixed>|null $instructions
 * @property string $default_model
 * @property string $tool
 * @property bool $is_builtin
 * @property string|null $locale
 * @property int $sort
 */
#[Fillable(['name', 'role_label', 'description', 'instructions', 'default_model', 'tool', 'sort'])]
class AgentTemplate extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'instructions' => 'array',
            'is_builtin' => 'boolean',
            'sort' => 'integer',
        ];
    }

    /**
     * The agents copied from this template.
     *
     * @return HasMany<AgentProfile, $this>
     */
    public function profiles(): HasMany
    {
        return $this->hasMany(AgentProfile::class, 'template_id');
    }
}
