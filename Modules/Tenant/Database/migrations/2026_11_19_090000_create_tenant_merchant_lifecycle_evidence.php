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
        Schema::create('tenant_merchant_source_state', function (Blueprint $t): void {
            $t->unsignedTinyInteger('id')->primary();
            $t->timestamp('recorded_at', 6);
        });
        DB::table('tenant_merchant_source_state')->insert(['id' => 1, 'recorded_at' => now()->utc()->format('Y-m-d H:i:s.u')]);
        Schema::create('tenant_merchant_legacy_scopes', function (Blueprint $t): void {
            // Central anonymous rollout diagnostics survive removal of the owning store.
            $t->unsignedBigInteger('tenant_id')->primary();
            $t->timestamp('recorded_at', 6);
        });
        Schema::create('tenant_merchant_events', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $t->unsignedTinyInteger('kind');
            $t->char('source_key', 64)->unique();
            $t->unsignedBigInteger('application_id')->nullable();
            $t->unsignedBigInteger('actor_id')->nullable();
            $t->unsignedTinyInteger('mode')->nullable();
            $t->tinyInteger('active')->nullable();
            $t->tinyInteger('is_test')->default(0);
            $t->timestamp('occurred_at', 6);
            $t->timestamp('recorded_at', 6);
            $t->index(['tenant_id', 'kind', 'id']);
            $t->index(['kind', 'occurred_at', 'id'], 'tenant_merchant_inception_window');
        });
        // Central retention metadata, not a tenant-owned business ledger. No personal payloads.
        Schema::create('deleted_tenant_merchant_inceptions', function (Blueprint $t): void {
            $t->unsignedBigInteger('id')->primary();
            $t->unsignedBigInteger('tenant_scope_id')->unique();
            $t->tinyInteger('is_test');
            $t->tinyInteger('provenance_known');
            $t->tinyInteger('baseline_proven');
            $t->timestamp('occurred_at', 6);
            $t->timestamp('recorded_at', 6);
            $t->timestamp('deletion_observed_at', 6);
        });
        foreach (DB::table('tenants')->whereNotExists(fn ($q) => $q->selectRaw('1')->from('tenant_merchant_events as proof')
            ->whereColumn('proof.tenant_id', 'tenants.id')->where('proof.kind', 1))->orderBy('id')->lazyById(200) as $tenant) {
            DB::table('tenant_merchant_legacy_scopes')->insert(['tenant_id' => $tenant->id, 'recorded_at' => now()->utc()->format('Y-m-d H:i:s.u')]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('tenant_merchant_events');
        Schema::dropIfExists('deleted_tenant_merchant_inceptions');
        Schema::dropIfExists('tenant_merchant_legacy_scopes');
        Schema::dropIfExists('tenant_merchant_source_state');
    }
};
