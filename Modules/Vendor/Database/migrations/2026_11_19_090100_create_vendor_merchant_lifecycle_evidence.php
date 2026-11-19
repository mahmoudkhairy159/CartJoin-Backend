<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vendor_merchant_source_state', function (Blueprint $t): void {
            $t->unsignedTinyInteger('id')->primary();
            $t->timestamp('recorded_at', 6);
        });
        DB::table('vendor_merchant_source_state')->insert(['id' => 1, 'recorded_at' => now()->utc()->format('Y-m-d H:i:s.u')]);
        Schema::create('vendor_merchant_legacy_scopes', function (Blueprint $t): void {
            $t->id();
            // Central anonymous rollout diagnostics; no business payload or cascading scope owner.
            $t->unsignedBigInteger('tenant_id');
            $t->unsignedBigInteger('vendor_id');
            $t->timestamp('recorded_at', 6);
            $t->unique(['tenant_id', 'vendor_id']);
        });
        Schema::create('vendor_merchant_events', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $t->unsignedBigInteger('vendor_id');
            $t->unsignedBigInteger('association_id');
            $t->unsignedTinyInteger('kind');
            $t->char('source_key', 64)->unique();
            $t->tinyInteger('is_test')->default(0);
            $t->tinyInteger('baseline_proven')->default(1);
            $t->timestamp('occurred_at', 6);
            $t->timestamp('recorded_at', 6);
            $t->index(['tenant_id', 'vendor_id', 'kind', 'id'], 'vendor_merchant_workspace');
            $t->index(['kind', 'occurred_at', 'id'], 'vendor_merchant_inception');
        });
        Schema::create('deleted_vendor_merchant_inceptions', function (Blueprint $t): void {
            $t->unsignedBigInteger('id')->primary();
            $t->unsignedBigInteger('tenant_scope_id');
            $t->unsignedBigInteger('vendor_scope_id');
            $t->unsignedBigInteger('association_id');
            $t->tinyInteger('is_test');
            $t->tinyInteger('provenance_known');
            $t->tinyInteger('baseline_proven');
            $t->timestamp('occurred_at', 6);
            $t->timestamp('recorded_at', 6);
            $t->timestamp('deletion_observed_at', 6);
            $t->unique(['tenant_scope_id', 'vendor_scope_id'], 'deleted_vendor_merchant_scope');
        });
        foreach (DB::table('tenant_vendors')->whereNotExists(fn ($q) => $q->selectRaw('1')->from('vendor_merchant_events as proof')
            ->whereColumn('proof.tenant_id', 'tenant_vendors.tenant_id')->whereColumn('proof.vendor_id', 'tenant_vendors.vendor_id')
            ->where('proof.kind', 1))->orderBy('id')->lazyById(200) as $link) {
            DB::table('vendor_merchant_legacy_scopes')->insertOrIgnore(['tenant_id' => $link->tenant_id,
                'vendor_id' => $link->vendor_id, 'recorded_at' => now()->utc()->format('Y-m-d H:i:s.u')]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('vendor_merchant_events');
        Schema::dropIfExists('deleted_vendor_merchant_inceptions');
        Schema::dropIfExists('vendor_merchant_legacy_scopes');
        Schema::dropIfExists('vendor_merchant_source_state');
    }
};
