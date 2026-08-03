<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1. Extend the status enum to include awaiting_confirmation and pending_approval.
        //    SQLite (test env) does not support ALTER COLUMN for enums, so we use
        //    a raw statement that is a no-op on SQLite.
        if (DB::getConnection()->getDriverName() !== 'sqlite') {
            DB::statement("ALTER TABLE payments MODIFY COLUMN status ENUM('pending','awaiting_confirmation','pending_approval','paid','failed','refunded','partial_refund') NOT NULL DEFAULT 'pending'");
        }

        // 2. Make provider_transaction_id nullable so manual and zero-total captures
        //    can coexist without unique-constraint collisions.
        Schema::table('payments', function (Blueprint $table) {
            $table->string('provider_transaction_id')->nullable()->change();
        });

        // 3. Drop the old plain composite unique — MySQL ignores nulls in unique
        //    constraints differently per storage engine. Rebuild with a raw index
        //    that explicitly excludes NULL provider_transaction_id rows.
        Schema::table('payments', function (Blueprint $table) {
            $table->dropUnique(['provider', 'provider_transaction_id']);
        });

        // 4. Create a null-tolerant unique index: only enforce uniqueness when
        //    provider_transaction_id is NOT NULL.
        DB::statement('
            CREATE UNIQUE INDEX payments_provider_provider_transaction_id_unique
            ON payments (provider, provider_transaction_id)
            WHERE provider_transaction_id IS NOT NULL
        ');
    }

    public function down(): void
    {
        // Reverse: drop the partial unique, restore NOT NULL, restore the plain
        // composite unique, shrink the enum back.
        DB::statement('DROP INDEX IF EXISTS payments_provider_provider_transaction_id_unique');

        Schema::table('payments', function (Blueprint $table) {
            $table->string('provider_transaction_id')->nullable(false)->change();
        });

        Schema::table('payments', function (Blueprint $table) {
            $table->unique(['provider', 'provider_transaction_id']);
        });

        if (DB::getConnection()->getDriverName() !== 'sqlite') {
            DB::statement("ALTER TABLE payments MODIFY COLUMN status ENUM('pending','paid','failed','refunded','partial_refund') NOT NULL DEFAULT 'pending'");
        }
    }
};
