<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Auftrag 121 E: when the file of the AI context was uploaded (shown next to its name). Null for files that came
 * before and for a context without a file.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('project_ai_contexts', function (Blueprint $table): void {
            $table->timestamp('file_uploaded_at')->nullable()->after('file_text');
        });
    }

    public function down(): void
    {
        Schema::table('project_ai_contexts', function (Blueprint $table): void {
            $table->dropColumn('file_uploaded_at');
        });
    }
};
