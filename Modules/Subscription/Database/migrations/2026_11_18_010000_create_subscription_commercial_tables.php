<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('subscription_plans', function (Blueprint $table): void {
            $table->id();
            $table->string('slug', 100);
            $table->unsignedInteger('version');
            $table->unsignedTinyInteger('billing_cycle')->default(1);
            $table->char('currency_code', 3);
            $table->decimal('price', 10, 2);
            $table->unsignedInteger('trial_days')->default(14);
            $table->unsignedInteger('grace_days')->default(7);
            $table->unsignedInteger('max_products')->nullable();
            $table->unsignedInteger('max_vendors')->nullable();
            $table->unsignedInteger('max_staff')->nullable();
            $table->unsignedTinyInteger('marketplace_enabled')->default(0);
            $table->unsignedTinyInteger('is_published')->default(0);
            $table->unsignedTinyInteger('is_active')->default(1);
            $table->unsignedTinyInteger('is_test')->default(1);
            $table->timestamps();
            $table->unique(['slug', 'version']);
            $table->rawIndex('is_published, is_active, slug, version DESC', 'subscription_plans_public_order_index');
        });
        Schema::create('subscription_plan_translations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('subscription_plan_id')->constrained('subscription_plans')->cascadeOnDelete();
            $table->string('locale', 5);
            $table->string('name');
            $table->text('description')->nullable();
            $table->unique(['subscription_plan_id', 'locale'], 'sub_plan_translation_locale_unique');
        });
        Schema::create('tenant_subscriptions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->unique()->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('plan_id')->constrained('subscription_plans')->restrictOnDelete();
            $table->foreignId('pending_plan_id')->nullable()->constrained('subscription_plans')->restrictOnDelete();
            $table->unsignedTinyInteger('status')->default(1);
            $table->timestamp('trial_ends_at')->nullable();
            $table->timestamp('period_starts_at');
            $table->timestamp('period_ends_at');
            $table->timestamp('grace_ends_at')->nullable();
            $table->unsignedTinyInteger('cancel_at_period_end')->default(0);
            $table->timestamp('cancelled_at')->nullable();
            $table->string('exception_code')->nullable();
            $table->unsignedBigInteger('exception_invoice_id')->nullable();
            $table->timestamps();
        });
        Schema::create('subscription_invoices', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('subscription_id')->constrained('tenant_subscriptions')->restrictOnDelete();
            $table->foreignId('plan_id')->constrained('subscription_plans')->restrictOnDelete();
            $table->string('number', 80)->unique();
            $table->string('idempotency_key', 100);
            $table->json('request_snapshot');
            $table->json('plan_snapshot');
            $table->char('currency_code', 3);
            $table->decimal('subtotal', 10, 2);
            $table->decimal('tax_total', 10, 2)->default(0);
            $table->decimal('total', 10, 2);
            $table->unsignedTinyInteger('status')->default(1);
            $table->unsignedTinyInteger('is_test')->default(1);
            $table->timestamp('period_starts_at');
            $table->timestamp('period_ends_at');
            $table->timestamp('due_at');
            $table->timestamp('paid_at')->nullable();
            $table->string('payment_reference', 150)->nullable();
            $table->string('failure_code')->nullable();
            $table->timestamps();
            $table->unique(['tenant_id', 'idempotency_key']);
            $table->index(['tenant_id', 'status']);
            $table->index(['tenant_id', 'id']);
        });
        Schema::create('subscription_quotes', function (Blueprint $table): void {
            $table->id();
            $table->uuid('reference')->unique();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('plan_id')->constrained('subscription_plans')->restrictOnDelete();
            $table->json('snapshot');
            $table->timestamp('expires_at');
            $table->timestamps();
        });
        Schema::create('subscription_change_requests', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('quote_id')->constrained('subscription_quotes')->restrictOnDelete();
            $table->foreignId('invoice_id')->nullable()->constrained('subscription_invoices')->restrictOnDelete();
            $table->string('idempotency_key', 100);
            $table->json('result');
            $table->timestamps();
            $table->unique(['tenant_id', 'idempotency_key']);
            $table->unique('quote_id');
        });
        Schema::create('subscription_payment_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('invoice_id')->constrained('subscription_invoices')->restrictOnDelete();
            $table->string('provider', 30);
            $table->string('event_id', 120);
            $table->char('currency_code', 3);
            $table->decimal('amount', 10, 2);
            $table->unsignedTinyInteger('succeeded');
            $table->timestamps();
            $table->unique(['provider', 'event_id']);
        });
        Schema::create('subscription_audit_entries', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('action', 80);
            $table->string('actor_guard', 30)->nullable();
            $table->unsignedBigInteger('actor_id')->nullable();
            $table->json('data');
            $table->timestamps();
            $table->index(['tenant_id', 'created_at']);
        });
        Schema::create('merchant_applications', function (Blueprint $table): void {
            $table->id();
            $table->uuid('reference')->unique();
            $table->string('idempotency_key', 100)->unique();
            $table->string('business_name');
            $table->string('owner_name');
            $table->string('phone', 20);
            $table->string('email')->nullable();
            $table->unsignedTinyInteger('requested_mode');
            $table->foreignId('plan_id')->nullable()->constrained('subscription_plans')->restrictOnDelete();
            $table->unsignedTinyInteger('status')->default(1);
            $table->foreignId('tenant_id')->nullable()->constrained('tenants')->nullOnDelete();
            $table->unsignedBigInteger('reviewer_id')->nullable();
            $table->text('review_notes')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();
            $table->index(['status', 'id']);
        });
    }

    public function down(): void
    {
        foreach (['merchant_applications', 'subscription_audit_entries', 'subscription_payment_events', 'subscription_change_requests', 'subscription_quotes', 'subscription_invoices', 'tenant_subscriptions', 'subscription_plan_translations', 'subscription_plans'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
