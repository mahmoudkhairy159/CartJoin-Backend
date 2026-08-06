<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Creates point lots, redemption reservations, and lot allocations.
 *
 * Lots enable FIFO partial expiry/restoration. Reservations model the cart
 * hold lifecycle. Allocations tie reservations to the specific lots funding
 * them so release/consume can restore exactly.
 *
 * All status fields are positive tinyInteger enums (first value = 1).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('loyalty_point_lots', function (Blueprint $table): void {
            $table->id();
            $table->uuid('public_id')->unique();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('loyalty_account_id')->constrained('loyalty_accounts')->cascadeOnDelete();
            $table->foreignId('source_transaction_id')->constrained('loyalty_transactions')->restrictOnDelete();
            $table->foreignId('program_version_id')->nullable(); // soft ref to version
            $table->bigInteger('original_points');
            $table->bigInteger('remaining_points');
            $table->bigInteger('reserved_points')->default(0);
            $table->timestamp('earned_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->tinyInteger('status')->unsigned()->default(1); // LotStatus
            $table->unsignedInteger('lock_version')->default(0);
            $table->timestamps();

            // FIFO index: account scope → status → earliest expiry → oldest.
            // Short name: default auto-name exceeds MySQL's 64-char identifier limit.
            $table->index(
                ['tenant_id', 'loyalty_account_id', 'status', 'expires_at', 'created_at', 'id'],
                'lpl_fifo_idx'
            );
            $table->index(['tenant_id', 'status', 'expires_at']);
            $table->index('source_transaction_id');
        });

        Schema::create('loyalty_redemption_reservations', function (Blueprint $table): void {
            $table->id();
            $table->uuid('public_id')->unique();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('loyalty_account_id')->constrained('loyalty_accounts')->cascadeOnDelete();
            $table->unsignedBigInteger('cart_id')->nullable(); // soft ref (no FK)
            $table->unsignedBigInteger('order_id')->nullable(); // soft ref (no FK)
            $table->foreignId('program_version_id')->nullable(); // soft ref
            $table->foreignId('currency_id')->nullable()->constrained('currencies')->restrictOnDelete();
            $table->bigInteger('requested_points');
            $table->bigInteger('reserved_points');
            $table->unsignedBigInteger('value_minor')->default(0);
            $table->tinyInteger('status')->unsigned()->default(1); // ReservationStatus
            $table->string('idempotency_key', 128);
            $table->string('policy_checksum', 128)->nullable();
            $table->timestamp('expires_at');
            $table->timestamp('consumed_at')->nullable();
            $table->timestamp('released_at')->nullable();
            $table->timestamp('expired_at')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'idempotency_key']);
            $table->index(
                ['tenant_id', 'loyalty_account_id', 'status'],
                'lrr_tenant_acct_status_idx'
            );
            $table->index(
                ['tenant_id', 'status', 'expires_at'],
                'lrr_tenant_status_exp_idx'
            );
            $table->index(['tenant_id', 'cart_id', 'status']);
            $table->index(['tenant_id', 'order_id']);
        });

        Schema::create('loyalty_reservation_allocations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('reservation_id')->constrained('loyalty_redemption_reservations')->cascadeOnDelete();
            $table->foreignId('point_lot_id')->constrained('loyalty_point_lots')->cascadeOnDelete();
            $table->bigInteger('points');
            $table->bigInteger('restored_points')->default(0);
            $table->timestamps();

            $table->unique(['reservation_id', 'point_lot_id'], 'lra_res_lot_uq');
            $table->index(['tenant_id', 'point_lot_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('loyalty_reservation_allocations');
        Schema::dropIfExists('loyalty_redemption_reservations');
        Schema::dropIfExists('loyalty_point_lots');
    }
};
