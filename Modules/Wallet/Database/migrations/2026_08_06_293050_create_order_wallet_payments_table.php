<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * T016 — order_wallet_payments (captured Wallet tender for an order).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('order_wallet_payments', function (Blueprint $table): void {
            $table->id();
            $table->uuid('public_id');
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('currency_id');
            $table->unsignedBigInteger('order_id');
            $table->unsignedBigInteger('wallet_account_id');
            $table->unsignedBigInteger('wallet_hold_id');
            $table->unsignedBigInteger('capture_ledger_entry_id')->nullable();
            $table->unsignedTinyInteger('status')->default(1); // RESERVED
            $table->decimal('eligible_remainder', 10, 2);
            $table->decimal('wallet_amount', 10, 2);
            $table->decimal('external_amount', 10, 2)->default('0.00');
            $table->decimal('captured_amount', 10, 2)->default('0.00');
            $table->decimal('restored_amount', 10, 2)->default('0.00');
            $table->string('idempotency_key', 191);
            $table->string('source_event_key', 191);
            $table->char('payload_hash', 64);
            $table->timestamp('captured_at')->nullable();
            $table->timestamp('released_at')->nullable();
            $table->timestamp('recovery_required_at')->nullable();
            $table->json('metadata')->nullable();
            $table->string('correlation_id', 191)->nullable();
            $table->timestamps();

            $table->foreign('tenant_id')->references('id')->on('tenants')->onDelete('cascade');
            $table->foreign('user_id')->references('id')->on('users')->onDelete('restrict');
            $table->foreign('currency_id')->references('id')->on('currencies')->onDelete('restrict');
            $table->foreign('wallet_account_id')->references('id')->on('wallet_accounts')->onDelete('restrict');
            $table->foreign('wallet_hold_id')->references('id')->on('wallet_holds')->onDelete('restrict');
            $table->foreign('capture_ledger_entry_id')->references('id')->on('wallet_ledger_entries')->onDelete('restrict');

            $table->unique(['tenant_id', 'order_id'], 'order_wallet_payments_tenant_order_unique');
            $table->unique(['tenant_id', 'idempotency_key'], 'order_wallet_payments_tenant_idempotency_unique');
            $table->unique(['tenant_id', 'source_event_key'], 'order_wallet_payments_tenant_source_unique');
            $table->unique('public_id', 'order_wallet_payments_public_id_unique');
            $table->unique('wallet_hold_id', 'order_wallet_payments_hold_unique');
            $table->unique('capture_ledger_entry_id', 'order_wallet_payments_capture_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_wallet_payments');
    }
};
