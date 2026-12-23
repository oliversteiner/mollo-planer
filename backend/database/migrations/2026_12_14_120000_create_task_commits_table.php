<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Several commits per task (Auftrag 48 A). The hashes move from tasks.commit into task_commits, in their order; «a, b»
 * is split. «none» (a done task on purpose without a commit) becomes tasks.without_commit, never a row. The old column
 * stays for now and is no longer read or written: nothing is lost if a value could not be read, and it goes in a later
 * migration.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('task_commits', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('task_id')->constrained()->cascadeOnDelete();
            $table->string('sha', 40);
            $table->unsignedInteger('position')->default(0);
            $table->timestamp('created_at')->nullable();
            // Leads with task_id, so it is the index on task_id as well.
            $table->unique(['task_id', 'sha']);
        });

        Schema::table('tasks', function (Blueprint $table): void {
            $table->boolean('without_commit')->default(false)->after('commit');
        });

        DB::table('tasks')->whereNotNull('commit')->orderBy('id')->chunkById(500, function ($tasks): void {
            $rows = [];

            foreach ($tasks as $task) {
                $hashes = [];

                foreach (preg_split('/[\s,]+/', trim((string) $task->commit), -1, PREG_SPLIT_NO_EMPTY) ?: [] as $part) {
                    if (strcasecmp($part, 'none') === 0) {
                        DB::table('tasks')->where('id', $task->id)->update(['without_commit' => true]);
                    } elseif (preg_match('/^[0-9a-f]{7,40}$/i', $part) === 1) {
                        $hashes[strtolower($part)] = true;
                    } else {
                        Log::warning('task_commits: value not taken over, it stays in tasks.commit', ['task_id' => $task->id, 'value' => $part]);
                    }
                }

                foreach (array_keys($hashes) as $position => $sha) {
                    $rows[] = ['task_id' => $task->id, 'sha' => $sha, 'position' => $position, 'created_at' => now()];
                }
            }

            if ($rows !== []) {
                DB::table('task_commits')->insert($rows);
            }
        });
    }

    public function down(): void
    {
        Schema::table('tasks', function (Blueprint $table): void {
            $table->dropColumn('without_commit');
        });

        Schema::dropIfExists('task_commits');
    }
};
