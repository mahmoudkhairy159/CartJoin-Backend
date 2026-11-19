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
        Schema::table('tenant_subscriptions', fn (Blueprint $t) => $t->unique(['id', 'tenant_id'], 'billing_lifecycle_subscription_owner'));
        Schema::table('subscription_invoices', fn (Blueprint $t) => $t->unique(['id', 'tenant_id', 'subscription_id'], 'billing_lifecycle_invoice_owner'));
        Schema::create('merchant_billing_lifecycle_state', function (Blueprint $t): void {
            $t->unsignedTinyInteger('id')->primary();
            $t->timestamp('recorded_at', 6);
        });
        $now = now()->utc()->format('Y-m-d H:i:s.u');
        DB::table('merchant_billing_lifecycle_state')->insert(['id' => 1, 'recorded_at' => $now]);
        Schema::create('merchant_billing_lifecycle_legacy', function (Blueprint $t): void {
            $t->foreignId('tenant_id')->primary()->constrained('tenants')->cascadeOnDelete();
            $t->timestamp('recorded_at', 6);
        });
        foreach (DB::table('tenant_subscriptions')->orderBy('id')->lazyById(200) as $row) {
            DB::table('merchant_billing_lifecycle_legacy')->insert(['tenant_id' => $row->tenant_id, 'recorded_at' => $now]);
        }
        // Anonymous source-availability metadata, not a billing/tenant business row.
        Schema::create('merchant_billing_lifecycle_unavailable', function (Blueprint $t): void {
            $t->unsignedBigInteger('tenant_scope_id')->primary();
            $t->tinyInteger('is_test');
            $t->timestamp('source_recorded_at', 6);
            $t->timestamp('deletion_observed_at', 6);
        });
        Schema::create('merchant_billing_lifecycle_deleted_episodes', function (Blueprint $t): void {
            $t->unsignedBigInteger('id')->primary();
            $t->unsignedBigInteger('tenant_scope_id');
            $t->uuid('episode_id')->unique();
            $t->unsignedTinyInteger('kind');
            $t->tinyInteger('is_test');
            $t->tinyInteger('baseline_proven');
            $t->timestamp('occurred_at', 6);
            $t->timestamp('recorded_at', 6);
            $t->timestamp('deletion_observed_at', 6);
            $t->index(['tenant_scope_id', 'occurred_at', 'id'], 'billing_deleted_episode_window');
        });
        Schema::create('merchant_billing_lifecycle_terms', function (Blueprint $t): void {
            $t->id();
            $this->owner($t);
            $t->unsignedTinyInteger('kind');
            $t->char('source_key', 64)->unique();
            $t->unsignedBigInteger('invoice_id')->nullable();
            $t->unsignedBigInteger('plan_id');
            $t->char('currency_code', 3);
            $t->decimal('amount', 10, 2);
            $t->tinyInteger('positive_capture_proven');
            $t->tinyInteger('is_test');
            $t->tinyInteger('baseline_proven');
            $t->unsignedBigInteger('terms_revision');
            $t->timestamp('period_start', 6);
            $t->timestamp('period_end', 6);
            $t->timestamp('grace_end', 6)->nullable();
            $t->timestamp('occurred_at', 6);
            $t->timestamp('recorded_at', 6);
            $t->json('snapshot');
            $t->unique(['id', 'tenant_id', 'subscription_id'], 'billing_lifecycle_term_scope');
            $this->invoice($t, 'billing_term_invoice_fk');
            $t->index(['tenant_id', 'subscription_id', 'id'], 'billing_term_owner_cursor');
        });
        Schema::create('merchant_billing_lifecycle_episodes', function (Blueprint $t): void {
            $t->id();
            $this->owner($t);
            $t->uuid('episode_id')->unique();
            $t->char('source_key', 64)->unique();
            $t->unsignedTinyInteger('kind');
            $t->unsignedBigInteger('invoice_id')->nullable();
            $t->unsignedBigInteger('original_term_id')->nullable();
            $t->tinyInteger('is_test');
            $t->tinyInteger('baseline_proven');
            $t->timestamp('occurred_at', 6);
            $t->timestamp('recorded_at', 6);
            $t->json('snapshot');
            $t->unique(['id', 'tenant_id', 'subscription_id'], 'billing_lifecycle_episode_scope');
            $t->foreign(['original_term_id', 'tenant_id', 'subscription_id'], 'billing_episode_term_fk')->references(['id', 'tenant_id', 'subscription_id'])->on('merchant_billing_lifecycle_terms')->restrictOnDelete();
            $this->invoice($t, 'billing_episode_invoice_fk');
            $t->index(['tenant_id', 'occurred_at', 'id'], 'billing_episode_window');
        });
        Schema::create('merchant_billing_lifecycle_invoice_links', function (Blueprint $t): void {
            $t->id();
            $this->owner($t);
            $t->unsignedBigInteger('invoice_id')->unique();
            $t->unsignedBigInteger('episode_id')->nullable();
            $t->tinyInteger('is_test');
            $t->tinyInteger('baseline_proven');
            $t->timestamp('recorded_at', 6);
            $t->json('snapshot');
            $this->invoice($t, 'billing_link_invoice_fk');
            $this->episode($t, 'billing_link_episode_fk');
        });
        Schema::create('merchant_billing_lifecycle_events', function (Blueprint $t): void {
            $t->id();
            $this->owner($t);
            $t->unsignedBigInteger('invoice_id')->nullable();
            $t->unsignedBigInteger('episode_id')->nullable();
            $t->unsignedTinyInteger('kind');
            $t->char('source_key', 64)->unique();
            $t->tinyInteger('is_test');
            $t->tinyInteger('baseline_proven');
            $t->timestamp('occurred_at', 6);
            $t->timestamp('recorded_at', 6);
            $t->json('snapshot');
            $this->invoice($t, 'billing_event_invoice_fk');
            $this->episode($t, 'billing_event_episode_fk');
            $t->index(['tenant_id', 'occurred_at', 'id'], 'billing_event_window');
        });
    }

    private function owner(Blueprint $t): void
    {
        $t->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
        $t->unsignedBigInteger('subscription_id');
        $t->foreign(['subscription_id', 'tenant_id'], 'bl_'.str_replace('merchant_billing_lifecycle_', '', $t->getTable()).'_subscription_fk')->references(['id', 'tenant_id'])->on('tenant_subscriptions')->cascadeOnDelete();
    }

    private function invoice(Blueprint $t, string $name): void
    {
        $t->foreign(['invoice_id', 'tenant_id', 'subscription_id'], $name)->references(['id', 'tenant_id', 'subscription_id'])->on('subscription_invoices')->restrictOnDelete();
    }

    private function episode(Blueprint $t, string $name): void
    {
        $t->foreign(['episode_id', 'tenant_id', 'subscription_id'], $name)->references(['id', 'tenant_id', 'subscription_id'])->on('merchant_billing_lifecycle_episodes')->restrictOnDelete();
    }

    public function down(): void
    {
        foreach (['events', 'invoice_links', 'episodes', 'terms', 'deleted_episodes', 'unavailable', 'legacy', 'state'] as $suffix) {
            Schema::dropIfExists('merchant_billing_lifecycle_'.$suffix);
        }
        Schema::table('subscription_invoices', fn (Blueprint $t) => $t->dropUnique('billing_lifecycle_invoice_owner'));
        Schema::table('tenant_subscriptions', fn (Blueprint $t) => $t->dropUnique('billing_lifecycle_subscription_owner'));
    }
};
