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
        Schema::create('merchant_offer_rollout', function (Blueprint $table): void {
            $table->unsignedTinyInteger('id')->primary();
            $table->timestamp('recorded_at', 6);
        });
        DB::table('merchant_offer_rollout')->insert(['id' => 1, 'recorded_at' => now()->utc()->format('Y-m-d H:i:s.u')]);
        Schema::create('merchant_offer_legacy_scopes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('vendor_id')->nullable();
            $table->unsignedBigInteger('legacy_count');
            $table->index(['tenant_id', 'vendor_id']);
        });
        // Freeze uncertainty once; later product deletion cannot erase earlier gaps.
        DB::table('products')->select('tenant_id', 'vendor_id')->selectRaw('COUNT(*) AS legacy_count')
            ->groupBy('tenant_id', 'vendor_id')->orderBy('tenant_id')->orderBy('vendor_id')
            ->chunk(200, function ($rows): void {
                foreach ($rows as $row) {
                    DB::table('merchant_offer_legacy_scopes')->insert((array) $row);
                }
            });
        Schema::create('merchant_product_origins', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('product_id');
            $table->unsignedBigInteger('vendor_id')->nullable();
            $table->tinyInteger('is_test');
            $table->timestamp('recorded_at', 6);
            $table->unique(['tenant_id', 'product_id']);
        });
        Schema::create('merchant_offer_observations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            // Source identities survive product deletion and cannot be retargeted.
            $table->unsignedBigInteger('product_id');
            $table->unsignedBigInteger('vendor_id')->nullable();
            $table->string('owner_key', 40);
            $table->tinyInteger('is_test');
            $table->tinyInteger('onset_proven');
            $table->timestamp('occurred_at', 6);
            $table->timestamp('recorded_at', 6);
            $table->unique(['tenant_id', 'product_id', 'owner_key'], 'merchant_offer_original_scope');
            $table->index(['tenant_id', 'vendor_id', 'recorded_at'], 'merchant_offer_scope_time');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('merchant_offer_observations');
        Schema::dropIfExists('merchant_product_origins');
        Schema::dropIfExists('merchant_offer_legacy_scopes');
        Schema::dropIfExists('merchant_offer_rollout');
    }
};
