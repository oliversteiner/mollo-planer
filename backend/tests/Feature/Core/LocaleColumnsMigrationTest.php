<?php

namespace Tests\Feature\Core;

use App\Models\Project;
use App\Models\User;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\Group;
use Tests\Concerns\CommittedData;
use Tests\TestCase;

/**
 * The columns for the language of an account and of a project get wider and back without loss (Auftrag 164 A). On MariaDB,
 * where a change of a column ends the transaction of the test: the data is committed and cleared by CommittedData.
 */
#[Group('mariadb')]
class LocaleColumnsMigrationTest extends TestCase
{
    use CommittedData;

    public function test_the_migration_widens_the_columns_and_goes_back_without_loss(): void
    {
        $user = User::factory()->create();
        $user->forceFill(['locale' => 'en'])->save();
        $project = Project::factory()->create(['locale' => 'en']);
        $migration = require database_path('migrations/2026_12_28_080000_widen_locale_of_users_and_projects.php');
        $values = fn (): array => [$user->fresh()?->getAttribute('locale'), $project->fresh()?->locale];

        $this->assertSame([[true, null], [false, 'de']], $this->columns());

        $migration->down();
        $this->assertSame(['en', 'en'], $values());
        $this->assertSame([[true, null], [false, 'de']], $this->columns());

        $migration->up();
        $this->assertSame(['en', 'en'], $values());
        $this->assertSame([[true, null], [false, 'de']], $this->columns());
        $project->update(['locale' => 'en']);
        $user->forceFill(['locale' => 'zh-Hant-TW'])->save();
        $this->assertSame('zh-Hant-TW', $user->fresh()?->getAttribute('locale'));
    }

    /** @return list<array{bool, string|null}> nullable and default of users.locale and projects.locale */
    private function columns(): array
    {
        return array_map(function (string $table): array {
            $column = collect(Schema::getColumns($table))->firstWhere('name', 'locale');
            // MariaDB says "NULL" for no default, SQLite nothing.
            $default = trim((string) $column['default'], "'");

            return [$column['nullable'], in_array($default, ['', 'NULL'], true) ? null : $default];
        }, ['users', 'projects']);
    }
}
