<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Auftrag 90: an idea that belongs to a project can be shown to all members of that project (the menu entry «Ideen»
 * of the project). Off by default: ideas stay private.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ideas', function (Blueprint $table): void {
            $table->boolean('visible_to_project')->default(false)->after('project_id');
            $table->index(['project_id', 'visible_to_project', 'status']);
        });
    }

    public function down(): void
    {
        Schema::table('ideas', function (Blueprint $table): void {
            $table->dropIndex(['project_id', 'visible_to_project', 'status']);
            $table->dropColumn('visible_to_project');
        });
    }
};
