<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The customers of the billing become contacts of the address book (Auftrag 135 A). The table is renamed, not copied:
 * every row keeps its id, and the foreign keys of projects and invoices follow the new name.
 *
 * MariaDB commits every change of a table at once, so an interruption leaves the steps before it done. Every step looks
 * first whether it is done; running the migration again finishes it, in both directions.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('customers')) {
            Schema::rename('customers', 'addressbook_contacts');
        }

        if (! Schema::hasColumn('addressbook_contacts', 'kind')) {
            Schema::table('addressbook_contacts', fn (Blueprint $table) => $table->string('kind', 16)->default('organization')->after('id'));
        }

        // Before the last step nobody works with the new table, so this may run twice.
        DB::table('addressbook_contacts')->where(fn ($query) => $query->whereNull('company')->orWhere('company', ''))->update(['kind' => 'person']);

        if (! Schema::hasColumn('addressbook_contacts', 'phone')) {
            Schema::table('addressbook_contacts', fn (Blueprint $table) => $table->string('phone', 40)->nullable()->after('email'));
        }

        if (! Schema::hasTable('addressbook_contactables')) {
            Schema::create('addressbook_contactables', function (Blueprint $table) {
                $table->id();
                $table->foreignId('contact_id')->constrained('addressbook_contacts')->restrictOnDelete();
                $table->morphs('contactable', 'addressbook_contactables_contactable_index');
                $table->string('role', 40)->default('');
                $table->timestamps();
                $table->unique(['contact_id', 'contactable_type', 'contactable_id', 'role'], 'addressbook_contactables_unique');
            });
        }
    }

    /** Gives back the table customers. Kind, phone and the links of contacts to other things have no place there and go. */
    public function down(): void
    {
        Schema::dropIfExists('addressbook_contactables');

        foreach (['phone', 'kind'] as $column) {
            if (Schema::hasTable('addressbook_contacts') && Schema::hasColumn('addressbook_contacts', $column)) {
                Schema::table('addressbook_contacts', fn (Blueprint $table) => $table->dropColumn($column));
            }
        }

        if (Schema::hasTable('addressbook_contacts')) {
            Schema::rename('addressbook_contacts', 'customers');
        }
    }
};
