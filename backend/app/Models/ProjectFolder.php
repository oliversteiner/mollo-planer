<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A folder of one person for the projects in the sidebar (Auftrag 117). It belongs neither to a project nor to the planer
 * file, and nobody else sees it.
 */
#[Fillable(['name', 'icon', 'position'])]
class ProjectFolder extends Model
{
    /** As many folders a person may have. */
    public const LIMIT = 30;

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return HasMany<ProjectFolderItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(ProjectFolderItem::class);
    }
}
