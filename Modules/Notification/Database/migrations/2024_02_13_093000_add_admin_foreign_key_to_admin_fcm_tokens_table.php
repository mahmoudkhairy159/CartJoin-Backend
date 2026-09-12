<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Completes `admin_fcm_tokens` with the foreign key its own migration cannot
 * declare.
 *
 * `2024_01_09_000000_create_admin_fcm_tokens_table` runs five weeks before
 * `2024_02_13_092951_create_admins_table` in the global, filename-sorted
 * migration order, and MySQL will not accept a constraint whose referenced
 * table is absent — so declaring it there failed `migrate:fresh` on the tenth
 * migration of 238. This runs immediately after `admins` is created, which is
 * the earliest point the constraint can exist.
 *
 * Dated to sit next to the table it depends on rather than at the end of
 * history: Laravel runs any migration missing from the `migrations` table
 * whatever its date, so an existing database picks this up on the next
 * `migrate` regardless, and a fresh one gets the constraint in a position
 * where the schema history reads in dependency order.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! $this->addable()) {
            return;
        }

        Schema::table('admin_fcm_tokens', function (Blueprint $table): void {
            $table->foreign('admin_id')->references('id')->on('admins')->onDelete('cascade');
        });
    }

    public function down(): void
    {
        if (! $this->supportsAlteringForeignKeys() || ! Schema::hasTable('admin_fcm_tokens')) {
            return;
        }

        if ($this->constraintExists()) {
            Schema::table('admin_fcm_tokens', function (Blueprint $table): void {
                $table->dropForeign(['admin_id']);
            });
        }
    }

    /** Only when the constraint can be added, and is not already there. */
    private function addable(): bool
    {
        return $this->supportsAlteringForeignKeys()
            && Schema::hasTable('admin_fcm_tokens')
            && Schema::hasTable('admins')
            && ! $this->constraintExists();
    }

    /**
     * Every database built before this migration existed already carries the
     * constraint, because the modules were migrated one at a time rather than
     * in one filename-sorted pass. Adding it again is an error, so it is
     * checked for rather than assumed absent.
     */
    private function constraintExists(): bool
    {
        foreach (Schema::getForeignKeys('admin_fcm_tokens') as $foreignKey) {
            if (in_array('admin_id', $foreignKey['columns'] ?? [], true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * SQLite cannot add a foreign key to an existing table — it would need the
     * whole table rebuilt — and the test suite runs with `DB_FOREIGN_KEYS=false`
     * anyway, so nothing there enforces one. The production schema (MySQL) ends
     * up exactly as it was before this migration split the constraint out.
     */
    private function supportsAlteringForeignKeys(): bool
    {
        return DB::getDriverName() !== 'sqlite';
    }
};
