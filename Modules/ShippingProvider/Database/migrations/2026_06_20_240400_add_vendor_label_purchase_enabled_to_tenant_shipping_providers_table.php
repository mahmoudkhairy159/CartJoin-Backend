<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * REQ-048-001: per-tenant, per-provider opt-in gate for the Vendor
 * label-purchase surface. Defaults to 0 (disabled) — no tenant silently
 * grants vendors label-spending capability on deploy; a Tenant Admin must
 * explicitly opt in per provider (Clarifications, 2026-07-10).
 *
 * Stored as unsignedTinyInteger (0/1) with NO boolean cast — the project's
 * standing rule (every enum and boolean column is unsignedTinyInteger; flags
 * read as plain ints 0/1, never a 'boolean' cast). Mirrors is_active on the
 * same table.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tenant_shipping_providers', function (Blueprint $table) {
            $table->unsignedTinyInteger('vendor_label_purchase_enabled')->default(0)->after('is_active');
        });
    }

    public function down(): void
    {
        Schema::table('tenant_shipping_providers', function (Blueprint $table) {
            $table->dropColumn('vendor_label_purchase_enabled');
        });
    }
};
