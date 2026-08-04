<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $driver = Schema::getConnection()->getDriverName();

        // 1. Extend the status enum to include awaiting_confirmation and
        //    pending_approval. MySQL needs an explicit MODIFY COLUMN; SQLite
        //    stores enums as varchar + CHECK, which the ->change() in step 2
        //    rebuilds anyway.
        if ($driver === 'mysql' || $driver === 'mariadb') {
            DB::statement("ALTER TABLE payments MODIFY COLUMN status ENUM('pending','awaiting_confirmation','pending_approval','paid','failed','refunded','partial_refund') NOT NULL DEFAULT 'pending'");
        }

        // 2. Make provider_transaction_id nullable so manual and zero-total
        //    captures — which have no provider-side reference at all — can be
        //    recorded.
        Schema::table('payments', function (Blueprint $table) {
            $table->string('provider_transaction_id')->nullable()->change();
        });

        // The composite unique on (provider, provider_transaction_id) is kept
        // as-is and deliberately NOT rebuilt as a partial index.
        //
        // A partial index (CREATE UNIQUE INDEX ... WHERE ...) is PostgreSQL /
        // SQLite syntax; MySQL rejects it outright, so the previous version of
        // this migration passed on the SQLite test database and then failed on
        // a real MySQL deployment.
        //
        // It is also unnecessary: every engine this project targets treats
        // NULLs as distinct in a UNIQUE index, so any number of manual and
        // zero-total payments can coexist with a NULL provider_transaction_id
        // while real provider references stay unique.
    }

    public function down(): void
    {
        $driver = Schema::getConnection()->getDriverName();

        // Rows written since `up()` may hold a NULL provider_transaction_id or
        // one of the two new statuses; both would break the tightened schema,
        // so normalise them before narrowing the columns back.
        DB::table('payments')
            ->whereNull('provider_transaction_id')
            ->update(['provider_transaction_id' => DB::raw("concat('legacy-', id)")]);

        DB::table('payments')
            ->whereIn('status', ['awaiting_confirmation', 'pending_approval'])
            ->update(['status' => 'pending']);

        Schema::table('payments', function (Blueprint $table) {
            $table->string('provider_transaction_id')->nullable(false)->change();
        });

        if ($driver === 'mysql' || $driver === 'mariadb') {
            DB::statement("ALTER TABLE payments MODIFY COLUMN status ENUM('pending','paid','failed','refunded','partial_refund') NOT NULL DEFAULT 'pending'");
        }
    }
};
