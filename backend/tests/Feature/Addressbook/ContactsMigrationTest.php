<?php

namespace Tests\Feature\Addressbook;

use App\Models\Invoice;
use App\Models\Project;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\Group;
use RuntimeException;
use Tests\TestCase;

/**
 * The customers become contacts of the address book (Auftrag 135 A) on data that exists: no row and no id is lost, the
 * foreign keys of projects and invoices still hold, the way back works, and an interruption at any statement is
 * finished by running the migration again.
 */
#[Group('mariadb')]
class ContactsMigrationTest extends TestCase
{
    private const int CUSTOMERS = 24;

    private Migration $migration;

    protected function setUp(): void
    {
        parent::setUp();

        Artisan::call('migrate:fresh');
        $this->migration = require database_path('migrations/2026_12_27_140000_turn_customers_into_addressbook_contacts.php');
        $this->migration->down();
        $this->fillOldTables();
    }

    protected function tearDown(): void
    {
        Artisan::call('migrate:fresh');

        parent::tearDown();
    }

    public function test_every_customer_keeps_its_id_and_data_and_gets_a_kind(): void
    {
        $before = $this->rows('customers');
        $links = $this->links();
        $this->assertCount(self::CUSTOMERS, $before);

        $this->migration->up();

        $this->assertFalse(Schema::hasTable('customers'));
        $this->assertSame($before, $this->rows('addressbook_contacts'));
        $this->assertSame($links, $this->links());
        $this->assertSame([3, 7], DB::table('addressbook_contacts')->where('kind', 'person')->orderBy('id')->pluck('id')->map(fn ($id): int => (int) $id)->all());
        $this->assertSame(0, DB::table('addressbook_contacts')->whereNotNull('phone')->count());
        $this->assertForeignKeysHold('addressbook_contacts');
    }

    public function test_the_way_back_gives_the_old_table_and_forward_again_the_new_one(): void
    {
        $before = $this->rows('customers');
        $columns = Schema::getColumnListing('customers');
        $links = $this->links();

        $this->migration->up();
        $this->migration->down();

        $this->assertFalse(Schema::hasTable('addressbook_contacts'));
        $this->assertFalse(Schema::hasTable('addressbook_contactables'));
        $this->assertSame($columns, Schema::getColumnListing('customers'));
        $this->assertSame($before, $this->rows('customers'));
        $this->assertSame($links, $this->links());
        $this->assertForeignKeysHold('customers');

        $this->migration->up();

        $this->assertSame($before, $this->rows('addressbook_contacts'));
        $this->assertSame($links, $this->links());
        $this->assertForeignKeysHold('addressbook_contacts');
    }

    public function test_an_interruption_at_any_statement_is_finished_by_the_next_run(): void
    {
        $before = $this->rows('customers');
        $links = $this->links();
        $stop = null;

        DB::listen(function (QueryExecuted $query) use (&$stop): void {
            if ($stop !== null && preg_match('/^\s*(alter|create|update|drop|insert|rename)/i', $query->sql) === 1 && --$stop === 0) {
                throw new RuntimeException('interrupted');
            }
        });

        foreach (['up' => 'addressbook_contacts', 'down' => 'customers'] as $direction => $table) {
            $interruptions = 0;

            for ($statement = 1; $statement < 40; $statement++) {
                $stop = $statement;

                try {
                    $this->migration->{$direction}();
                    $stop = null;
                    break;
                } catch (RuntimeException) {
                    $stop = null;
                    $interruptions++;
                }

                $this->migration->{$direction}();
                $this->assertSame($before, $this->rows($table), "{$direction}, stopped after statement {$statement}");
                $this->assertSame($links, $this->links());

                // Back to the start for the next statement.
                $this->migration->{$direction === 'up' ? 'down' : 'up'}();
            }

            $this->assertGreaterThanOrEqual(4, $interruptions, $direction);
            $this->assertSame($before, $this->rows($table));
            $this->assertForeignKeysHold($table);
        }
    }

    /** One customer is a person (no company), one has an empty company, one is archived, one has an invoice. */
    private function fillOldTables(): void
    {
        for ($id = 1; $id <= self::CUSTOMERS; $id++) {
            DB::table('customers')->insert([
                'id' => $id,
                'company' => match ($id) {
                    3 => null, 7 => '', default => "Firma {$id} AG"
                },
                'name' => "Person {$id}", 'street' => 'Seeweg', 'house_number' => (string) $id, 'postal_code' => '3000', 'city' => 'Bern', 'country' => 'CH',
                'email' => "person{$id}@example.com", 'locale' => $id % 2 === 0 ? 'en' : 'de', 'notes' => $id === 5 ? 'Zahlt spät.' : null,
                'archived_at' => $id === 9 ? '2026-12-01 08:00:00' : null, 'created_at' => '2026-11-26 09:00:00', 'updated_at' => '2026-11-27 09:00:00',
            ]);
        }

        // A gap in the ids, as after a deletion: a copy with new ids would show.
        DB::table('customers')->where('id', 12)->update(['id' => 112]);

        foreach ([1, 3, 112] as $customer) {
            $project = Project::factory()->create();
            DB::table('projects')->where('id', $project->id)->update(['customer_id' => $customer]);
        }

        DB::table('invoices')->insert(['customer_id' => 5, 'status' => 'draft', 'currency' => 'CHF', 'total_cents' => 0, 'locale' => 'de', 'created_at' => '2026-12-02 09:00:00', 'updated_at' => '2026-12-02 09:00:00']);
        $this->assertSame(1, Invoice::query()->count());
    }

    /** @return list<array<string, mixed>> the columns both tables have */
    private function rows(string $table): array
    {
        return DB::table($table)->orderBy('id')
            ->get(['id', 'company', 'name', 'street', 'house_number', 'postal_code', 'city', 'country', 'email', 'locale', 'notes', 'archived_at', 'created_by', 'created_at', 'updated_at'])
            ->map(fn (object $row): array => (array) $row)->all();
    }

    /** @return array<string, array<int, int|null>> */
    private function links(): array
    {
        return [
            'projects' => DB::table('projects')->orderBy('id')->pluck('customer_id', 'id')->all(),
            'invoices' => DB::table('invoices')->orderBy('id')->pluck('customer_id', 'id')->all(),
        ];
    }

    private function assertForeignKeysHold(string $table): void
    {
        foreach (['projects', 'invoices'] as $from) {
            $targets = collect(Schema::getForeignKeys($from))->filter(fn (array $key): bool => $key['columns'] === ['customer_id'])->pluck('foreign_table')->values()->all();
            $this->assertSame([$table], $targets, $from);
        }

        // A customer with an invoice cannot be deleted, and nobody can point at one that does not exist.
        foreach ([fn () => DB::table($table)->where('id', 5)->delete(), fn () => DB::table('invoices')->update(['customer_id' => 999])] as $forbidden) {
            try {
                $forbidden();
                $this->fail('The foreign key does not hold.');
            } catch (QueryException) {
                $this->assertSame(self::CUSTOMERS, DB::table($table)->count());
            }
        }
    }
}
