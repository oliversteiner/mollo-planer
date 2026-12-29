<?php

namespace Tests\Feature\Core;

use App\Models\Project;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\Group;
use Tests\Concerns\CommittedData;
use Tests\TestCase;

/** The table of the activity log comes and goes without touching another one (Auftrag 53 A). */
#[Group('mariadb')]
class ActivityLogMigrationTest extends TestCase
{
    use CommittedData;

    public function test_the_migration_goes_back_and_up_again_and_leaves_everything_else_alone(): void
    {
        $user = User::factory()->create();
        $project = Project::factory()->create();
        $tables = $this->tables();
        $migration = require database_path('migrations/2026_12_29_060000_create_activity_log_table.php');

        $migration->down();
        $this->assertSame(array_values(array_diff($tables, ['activity_log'])), $this->tables());
        $this->assertTrue($user->fresh()?->is($user));
        $this->assertTrue($project->fresh()?->is($project));

        $migration->up();
        $this->assertSame($tables, $this->tables());
        $this->assertSame(0, DB::table('activity_log')->count(), 'nothing is filled in from older data');
    }

    public function test_every_filter_of_the_log_has_an_index_and_the_references_let_go(): void
    {
        $indexes = array_map(fn (array $index): string => implode(',', $index['columns']), Schema::getIndexes('activity_log'));

        foreach (['created_at', 'batch_id', 'project_id,id', 'subject_type,subject_id,id', 'actor_id,id', 'actor_kind,id'] as $columns) {
            $this->assertContains($columns, $indexes);
        }

        $keys = collect(Schema::getForeignKeys('activity_log'))->mapWithKeys(fn (array $key): array => [$key['columns'][0] => [$key['foreign_table'], strtolower($key['on_delete'])]])->sortKeys()->all();
        $this->assertSame(['actor_id' => ['users', 'set null'], 'project_id' => ['projects', 'set null']], $keys);
    }

    /** @return list<string> */
    private function tables(): array
    {
        $tables = Schema::getTableListing(schema: Schema::getCurrentSchemaListing(), schemaQualified: false);
        sort($tables);

        return array_values($tables);
    }
}
