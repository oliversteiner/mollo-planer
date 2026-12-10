<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Ideas as proposals (Auftrag 83): an idea can be addressed to a person, who adopts or discards it. kind says what
 * adopting makes: a new project (project) or an addition to the idea's project (plan); null for a private idea. Who
 * adopted or discarded it and when are kept for the author (an agent reads them with list_ideas).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ideas', function (Blueprint $table): void {
            $table->foreignId('addressed_to_user_id')->nullable()->after('user_id')->constrained('users')->nullOnDelete();
            $table->string('kind', 20)->nullable()->after('status'); // project, plan; null: a private idea
            $table->string('discard_reason', 500)->nullable()->after('adopted_at');
            $table->timestamp('discarded_at')->nullable()->after('discard_reason');
            $table->foreignId('discarded_by_user_id')->nullable()->after('discarded_at')->constrained('users')->nullOnDelete();
            $table->foreignId('adopted_project_id')->nullable()->after('adopted_at')->constrained('projects')->nullOnDelete();
            $table->foreignId('adopted_by_user_id')->nullable()->after('adopted_project_id')->constrained('users')->nullOnDelete();

            $table->index(['addressed_to_user_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::table('ideas', function (Blueprint $table): void {
            // The foreign key first: MariaDB keeps the composite index for it otherwise.
            $table->dropForeign(['addressed_to_user_id']);
            $table->dropIndex(['addressed_to_user_id', 'status']);
            $table->dropColumn('addressed_to_user_id');
            $table->dropConstrainedForeignId('adopted_by_user_id');
            $table->dropConstrainedForeignId('adopted_project_id');
            $table->dropConstrainedForeignId('discarded_by_user_id');
            $table->dropColumn(['kind', 'discard_reason', 'discarded_at']);
        });
    }
};
