<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * An orphan webhook event — one whose provider reference matches no payment —
 * is quarantined for audit rather than dropped. It has no tenant by
 * definition, and the previous code wrote tenant_id = 0, which violates the
 * foreign key to `tenants` and turned every orphan into a 500.
 *
 * NULL is the honest representation of "no tenant could be resolved".
 */
return new class extends Migration
{
    public function up(): void
    {
        // Clear any sentinel rows written before the column allowed NULL.
        DB::table('payment_events')->where('tenant_id', 0)->update(['tenant_id' => null]);

        Schema::table('payment_events', function (Blueprint $table) {
            $table->unsignedBigInteger('tenant_id')->nullable()->change();
        });
    }

    public function down(): void
    {
        // Quarantined orphans cannot be given a tenant, so they are removed
        // rather than silently reassigned to an arbitrary one.
        DB::table('payment_events')->whereNull('tenant_id')->delete();

        Schema::table('payment_events', function (Blueprint $table) {
            $table->unsignedBigInteger('tenant_id')->nullable(false)->change();
        });
    }
};
