<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Auftrag 110: ideas can be archived, and an adopted one says with what and when it was implemented. Only new columns.
 * Ideas adopted before go to the archive with the time of their adoption, as every newly adopted one does from now on;
 * nothing else of them changes (updated_at stays).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ideas', function (Blueprint $table): void {
            $table->dateTime('archived_at')->nullable()->index();
            $table->string('implemented_ref')->nullable();
            $table->date('implemented_at')->nullable();
        });

        DB::table('ideas')->where('status', 'adopted')->update(['archived_at' => DB::raw('coalesce(adopted_at, updated_at)')]);
    }

    public function down(): void
    {
        Schema::table('ideas', function (Blueprint $table): void {
            $table->dropIndex(['archived_at']);
            $table->dropColumn(['archived_at', 'implemented_ref', 'implemented_at']);
        });
    }
};
