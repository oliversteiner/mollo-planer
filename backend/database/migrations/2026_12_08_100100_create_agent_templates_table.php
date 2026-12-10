<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Templates of agents (Auftrag 76 A): a role with instructions an admin copies into a new agent. The built-in ones have a
 * key (planner, coder, ux, docs) and are written by agents:sync-templates; their shipped text stays in the language files,
 * so a changed one can be told apart and reset. Own templates have no key. Instructions are a TipTap document (RichText).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('agent_templates', function (Blueprint $table) {
            $table->id();
            $table->string('key', 64)->nullable()->unique();
            $table->string('name', 120);
            $table->string('role_label', 60)->nullable();
            $table->string('description', 300);
            $table->json('instructions')->nullable();
            $table->string('default_model', 32);
            $table->string('tool', 32)->default('claude_code');
            $table->boolean('is_builtin')->default(false);
            // The language the built-in text was written in (the standard language of the installation at the time).
            $table->string('locale', 5)->nullable();
            $table->unsignedInteger('sort')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('agent_templates');
    }
};
