<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The activity log (Auftrag 53, docs/protokoll.md §4): who changed what, when and through which entrance. Append-only.
 * It starts with this migration, nothing is filled in from older data.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('activity_log', function (Blueprint $table): void {
            $table->id();
            $table->timestamp('created_at')->useCurrent()->index();
            // Null: nobody signed in, or a deleted account (then actor_kind is still user or agent).
            $table->unsignedBigInteger('actor_id')->nullable();
            $table->string('actor_kind', 10);
            $table->string('channel', 12);
            $table->string('access', 80)->nullable();
            $table->char('batch_id', 26)->nullable()->index();
            $table->unsignedBigInteger('project_id')->nullable();
            $table->string('subject_type', 40);
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->string('subject_label', 200)->nullable();
            $table->string('action', 20);
            $table->json('changes')->nullable();

            // Each filter reads the newest first, by id.
            $table->index(['project_id', 'id']);
            $table->index(['subject_type', 'subject_id', 'id']);
            $table->index(['actor_id', 'id']);
            $table->index(['actor_kind', 'id']);

            $table->foreign('actor_id')->references('id')->on('users')->nullOnDelete();
            $table->foreign('project_id')->references('id')->on('projects')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('activity_log');
    }
};
