<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table): void {
            $table->unsignedInteger('review_revision')->default(1);
            $table->unique(['id', 'tenant_id'], 'products_review_owner_unique');
        });
        Schema::create('product_review_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('product_id');
            // Seller and actor are historical references, not mutable ownership joins.
            $table->unsignedBigInteger('vendor_id')->nullable();
            $table->unsignedTinyInteger('action')->comment('1=submitted,2=approved,3=rejected,4=invalidated');
            $table->unsignedTinyInteger('actor_type')->comment('1=platform,2=tenant,3=vendor,4=system,5=unknown');
            $table->unsignedBigInteger('actor_id')->nullable();
            $table->unsignedInteger('result_revision');
            $table->unsignedTinyInteger('from_status');
            $table->unsignedTinyInteger('to_status');
            $table->string('idempotency_key', 36);
            $table->string('payload_hash', 64);
            $table->string('content_fingerprint', 64);
            $table->json('snapshot');
            $table->text('message');
            $table->timestamp('occurred_at');
            $table->unique(['product_id', 'idempotency_key'], 'product_review_request_unique');
            $table->unique(['product_id', 'result_revision'], 'product_review_revision_unique');
            $table->index(['tenant_id', 'vendor_id', 'action', 'id']);
            $table->foreign(['product_id', 'tenant_id'], 'product_review_owner_fk')
                ->references(['id', 'tenant_id'])->on('products')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_review_events');
        Schema::table('products', function (Blueprint $table): void {
            $table->dropUnique('products_review_owner_unique');
            $table->dropColumn('review_revision');
        });
    }
};
