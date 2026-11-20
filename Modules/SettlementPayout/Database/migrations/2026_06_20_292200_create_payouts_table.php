<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payouts', function (Blueprint $table) {
            $table->id();

            $table->string('payout_number', 64)->nullable();

            $table->unsignedBigInteger('tenant_id');
            $table->foreign('tenant_id')->references('id')->on('tenants')->onDelete('cascade');

            // Soft cross-module references — no FK constraints
            $table->unsignedBigInteger('vendor_id');
            $table->unsignedBigInteger('settlement_id')->nullable();
            $table->unsignedBigInteger('vendor_payout_account_id')->nullable();
            $table->json('destination_snapshot')->nullable();
            $table->string('idempotency_key', 191)->nullable();

            $table->decimal('amount', 12, 2)->default(0);
            $table->unsignedBigInteger('currency_id');
            $table->foreign('currency_id')->references('id')->on('currencies')->onDelete('restrict');
            $table->string('provider')->nullable();
            $table->string('provider_reference')->nullable();
            $table->string('transfer_reference')->nullable();
            $table->timestamp('transferred_at')->nullable();
            $table->string('proof_reference')->nullable();
            $table->text('note')->nullable();
            $table->string('failure_code')->nullable();
            $table->text('failure_reason')->nullable();

            // PayoutStatus enum (int-backed): pending=1, processing=2, ...
            // @see \Modules\SettlementPayout\App\Enums\PayoutStatus
            $table->unsignedTinyInteger('status')->default(1);

            $table->timestamp('paid_at')->nullable();
            $table->timestamp('processing_at')->nullable();
            $table->timestamp('held_at')->nullable();
            $table->text('hold_reason')->nullable();
            $table->nullableMorphs('held_by');
            $table->timestamp('failed_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();

            $table->timestamps();

            $table->index(['tenant_id', 'created_at'], 'payouts_tenant_created_idx');
            $table->index('created_at', 'payouts_admin_created_idx');
            $table->index(['tenant_id', 'vendor_id', 'created_at'], 'payouts_tenant_vendor_created_idx');
            $table->index(['tenant_id', 'status', 'created_at'], 'payouts_tenant_status_created_idx');
            $table->index('settlement_id');
            $table->unique(['tenant_id', 'payout_number']);
            $table->unique(['tenant_id', 'settlement_id'], 'payouts_settlement_unique');
            $table->unique(['tenant_id', 'idempotency_key'], 'payouts_idempotency_unique');
            $table->index(['tenant_id', 'vendor_id', 'status', 'created_at'], 'payouts_tenant_vendor_status_created_idx');
            $table->index(['tenant_id', 'status', 'processing_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payouts');
    }
};
