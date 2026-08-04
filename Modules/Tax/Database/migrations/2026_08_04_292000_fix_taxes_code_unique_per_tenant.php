<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * REQ-054-001 — close the per-tenant-uniqueness gap on `taxes.code`.
 *
 * `taxes.code` was declared with a bare global `->unique()` in
 * 2026_06_20_290300_create_taxes_table.php, which violates the
 * constitution's per-tenant-uniqueness rule (the same rule that governs
 * SKUs, coupon codes, and slugs): two tenants cannot both use the human-
 * readable code "VAT". This migration converts the constraint to a
 * composite `unique(['tenant_id', 'code'])`.
 *
 * Index trap — the live create migration declares BOTH:
 *   $table->string('code', 50)->unique();        // taxes_code_unique
 *   $table->index(['tenant_id', 'code']);        // taxes_tenant_id_code_index
 * A naive `dropUnique(['code']); unique(['tenant_id', 'code'])` would leave
 * the redundant non-unique composite index in place and can collide with the
 * new unique composite on the same column pair on MySQL. So `up()` drops the
 * global unique AND the redundant non-unique composite before adding the
 * unique composite, and `down()` restores both in reverse order.
 *
 * Index names follow Laravel's `{table}_{cols}_{type}` convention, read from
 * the create migration's column order (not discovered by querying the DB).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('taxes', function (Blueprint $table) {
            // 1. Drop the global unique on `code` (taxes_code_unique).
            $table->dropUnique(['code']);

            // 2. Drop the redundant non-unique composite (taxes_tenant_id_code_index)
            //    so the new unique composite on the same column pair does not leave a
            //    duplicate index behind.
            $table->dropIndex(['tenant_id', 'code']);

            // 3. Add the per-tenant composite unique (taxes_tenant_id_code_unique).
            $table->unique(['tenant_id', 'code']);
        });
    }

    public function down(): void
    {
        Schema::table('taxes', function (Blueprint $table) {
            // Reverse order of up().
            $table->dropUnique(['tenant_id', 'code']);
            $table->index(['tenant_id', 'code']);
            $table->unique('code');
        });
    }
};
