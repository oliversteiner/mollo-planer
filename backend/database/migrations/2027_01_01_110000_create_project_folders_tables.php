<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Auftrag 117: folders a person sorts the projects into, seen only by that person. The place of a project has a table of
 * its own, not a column in project_user: whoever has projects.viewAll sees projects without being a member. The name is
 * unique per person, kept by App\Services\ProjectFolders (an index would refuse two folders that swap their names).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('project_folders', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name', 60);
            $table->string('icon')->nullable();
            $table->unsignedInteger('position')->default(0);
            $table->timestamps();
            $table->index(['user_id', 'position']);
        });

        Schema::create('project_folder_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('project_folder_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('position')->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'project_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('project_folder_items');
        Schema::dropIfExists('project_folders');
    }
};
