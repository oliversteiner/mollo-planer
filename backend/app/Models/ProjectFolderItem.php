<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/** In which folder a person keeps a project (Auftrag 117): at most one per person and project. */
#[Fillable(['user_id', 'project_id', 'project_folder_id', 'position'])]
class ProjectFolderItem extends Model {}
