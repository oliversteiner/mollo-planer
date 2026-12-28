<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Room for every language code (BCP 47, for example "zh-Hant-TW"): 16 characters in place of 5. The values stay. The way
 * back works as long as no longer code is stored; with one the database refuses it, nothing is cut.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->resize(16);
    }

    public function down(): void
    {
        $this->resize(5);
    }

    private function resize(int $length): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->string('locale', $length)->nullable()->change());
        Schema::table('projects', fn (Blueprint $table) => $table->string('locale', $length)->default('de')->change());
    }
};
