<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The persona of an agent account (Auftrag 76 A), one row per agent. A copy of a template, independent of it afterwards:
 * template_id only tells where it came from (null when made without one or when the template was deleted). Agents made
 * before have no row and stay valid. No secrets here; the working folder stays on the computer (CLI).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('agent_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('template_id')->nullable()->constrained('agent_templates')->nullOnDelete();
            $table->timestamp('template_copied_at')->nullable();
            $table->string('role_label', 60)->nullable();
            $table->json('instructions')->nullable();
            $table->string('default_model', 32);
            $table->string('tool', 32)->default('claude_code');
            $table->string('start_prompt', 500)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('agent_profiles');
    }
};
