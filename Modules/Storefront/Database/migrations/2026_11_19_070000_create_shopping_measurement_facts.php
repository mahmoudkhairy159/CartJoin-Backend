<?php

declare(strict_types=1);
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Modules\Storefront\App\Enums\ShoppingMeasurementActor;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shopping_measurement_policies', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('tenant_id')->unique()->constrained('tenants')->cascadeOnDelete();
            $t->tinyInteger('enabled')->default(0);
            $t->unsignedInteger('notice_version')->default(1);
            $t->timestamp('first_enabled_at', 6)->nullable();
            $t->timestamps(6);
        });
        Schema::create('shopping_measurement_policy_changes', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $t->unsignedInteger('notice_version');
            $t->tinyInteger('enabled');
            $t->timestamp('occurred_at', 6);
            $t->unique(['tenant_id', 'notice_version'], 'shopping_policy_version_unique');
        });
        Schema::create('shopping_journeys', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $t->char('token_hash', 64)->unique();
            $t->unsignedInteger('policy_version');
            $t->tinyInteger('actor_kind')->default(ShoppingMeasurementActor::ANONYMOUS->value);
            $t->char('actor_hash', 64)->nullable();
            $t->tinyInteger('is_test')->default(0);
            $t->timestamp('test_marked_at', 6)->nullable();
            $t->timestamp('event_limit_reached_at', 6)->nullable();
            $t->unsignedInteger('next_sequence')->default(0);
            $t->timestamp('admitted_at', 6);
            $t->timestamp('expires_at', 6);
            $t->timestamp('revoked_at', 6)->nullable();
            $t->timestamp('context_invalidated_at', 6)->nullable();
            $t->timestamp('observed_at', 6);
            $t->timestamps(6);
            $t->unique(['id', 'tenant_id'], 'shopping_journey_owner_unique');
            $t->index(['tenant_id', 'admitted_at']);
        });
        Schema::create('shopping_journey_bindings', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $t->unsignedBigInteger('journey_id');
            $t->tinyInteger('actor_kind');
            $t->char('actor_hash', 64);
            $t->timestamp('observed_at', 6);
            $t->foreign(['journey_id', 'tenant_id'], 'shopping_binding_owner_fk')->references(['id', 'tenant_id'])->on('shopping_journeys')->cascadeOnDelete();
        });
        Schema::create('shopping_funnel_events', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $t->unsignedBigInteger('journey_id');
            $t->tinyInteger('kind');
            $t->unsignedInteger('sequence');
            $t->char('key_hash', 64);
            $t->char('payload_hash', 64);
            $t->unsignedBigInteger('product_id')->nullable();
            $t->unsignedBigInteger('variant_id')->nullable();
            $t->unsignedBigInteger('cart_id')->nullable();
            $t->unsignedBigInteger('invoice_id')->nullable();
            $t->unsignedBigInteger('submission_receipt_id')->nullable();
            $t->unsignedInteger('before_quantity')->nullable();
            $t->unsignedInteger('after_quantity')->nullable();
            $t->json('vendor_ids');
            $t->json('child_orders');
            $t->tinyInteger('is_test')->default(0);
            $t->timestamp('occurred_at', 6);
            $t->timestamp('observed_at', 6);
            $t->foreign(['journey_id', 'tenant_id'], 'shopping_event_owner_fk')->references(['id', 'tenant_id'])->on('shopping_journeys')->cascadeOnDelete();
            $t->unique(['journey_id', 'sequence'], 'shopping_event_sequence_unique');
            $t->unique(['journey_id', 'kind', 'key_hash'], 'shopping_event_dedupe_unique');
            $t->unique(['tenant_id', 'invoice_id'], 'shopping_placed_invoice_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shopping_funnel_events');
        Schema::dropIfExists('shopping_journey_bindings');
        Schema::dropIfExists('shopping_journeys');
        Schema::dropIfExists('shopping_measurement_policy_changes');
        Schema::dropIfExists('shopping_measurement_policies');
    }
};
