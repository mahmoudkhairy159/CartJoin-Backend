<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * status is a positive tinyInteger (1=active, 2=captured, 3=released,
 * 4=expired). wallet_account_id FK is restrict (not cascade) so account
 * removal cannot erase financial history.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('wallet_holds', function (Blueprint $table) {
            $table->id();
            $table->uuid('public_id')->nullable();

            $table->unsignedBigInteger('tenant_id');
            $table->foreign('tenant_id')->references('id')->on('tenants')->onDelete('cascade');

            $table->unsignedBigInteger('wallet_account_id');
            $table->foreign('wallet_account_id')->references('id')->on('wallet_accounts')->onDelete('restrict');

            $table->unsignedBigInteger('currency_id');
            $table->foreign('currency_id')->references('id')->on('currencies')->onDelete('restrict');

            $table->decimal('amount', 10, 2)->default('0.00');
            $table->unsignedTinyInteger('status')->default(1);

            $table->string('idempotency_key', 191);
            $table->string('source_event_key', 191);
            $table->char('payload_hash', 64);

            // Soft references (cart, order)
            $table->unsignedBigInteger('cart_id')->nullable();
            $table->unsignedBigInteger('order_id')->nullable();
            $table->string('payment_attempt_key', 191)->nullable();
            $table->unsignedBigInteger('captured_ledger_entry_id')->nullable()->unique();
            $table->foreign('captured_ledger_entry_id')->references('id')->on('wallet_ledger_entries')->onDelete('restrict');

            $table->timestamp('expires_at');
            $table->timestamp('captured_at')->nullable();
            $table->timestamp('released_at')->nullable();
            $table->timestamp('expired_at')->nullable();
            $table->string('release_reason', 191)->nullable();
            $table->json('metadata')->nullable();
            $table->string('correlation_id', 191)->nullable();

            $table->timestamps();

            $table->index(['tenant_id', 'wallet_account_id']);
            $table->index(['tenant_id', 'expires_at']);
            $table->unique(['tenant_id', 'idempotency_key'], 'wallet_holds_tenant_idempotency_unique');
            $table->unique(['tenant_id', 'source_event_key'], 'wallet_holds_tenant_source_unique');
            $table->unique('public_id', 'wallet_holds_public_id_unique');

            // Status-bearing indexes must be created against the semantic
            // tinyInteger `status` column, since every hold lookup
            // (active-for-cart, expiry sweep, order release) filters on status.
            $table->index(['tenant_id', 'wallet_account_id', 'status'], 'wallet_holds_tenant_account_status_index');
            $table->index(['tenant_id', 'status', 'expires_at'], 'wallet_holds_tenant_status_expires_index');
            $table->index(['tenant_id', 'cart_id', 'status'], 'wallet_holds_tenant_cart_status_index');
            $table->index(['tenant_id', 'order_id', 'status'], 'wallet_holds_tenant_order_status_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('wallet_holds');
    }
};
