<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * REQ-032-005 — boolean feature flags, evaluable per tenant.
 *
 * `tenant_id` NULL is the platform-wide default row for a key; a row with a
 * concrete `tenant_id` is that tenant's override.
 *
 * NOTE on the unique index: `unique(tenant_id, key)` constrains the tenant
 * override rows, but MySQL (like every SQL engine) treats NULLs as distinct
 * in a unique index, so it does NOT prevent two platform-wide rows for the
 * same key. That invariant is therefore enforced in FeatureFlagRepository,
 * which resolves the platform row via `whereNull('tenant_id')` + firstOrNew
 * rather than a plain updateOrCreate.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('feature_flags', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->nullable()->constrained('tenants')->cascadeOnDelete();
            $table->string('key');
            $table->boolean('is_enabled')->default(false);
            $table->nullableMorphs('created_by');
            $table->nullableMorphs('updated_by');
            $table->timestamps();

            $table->unique(['tenant_id', 'key']);
            $table->index('key');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('feature_flags');
    }
};
