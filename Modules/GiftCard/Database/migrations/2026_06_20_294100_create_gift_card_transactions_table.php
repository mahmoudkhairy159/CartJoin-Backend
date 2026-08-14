<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('gift_card_transactions', function (Blueprint $table) {
            $table->id();

            $table->unsignedBigInteger('tenant_id');
            $table->foreign('tenant_id')->references('id')->on('tenants')->onDelete('cascade');

            $table->unsignedBigInteger('gift_card_id');
            $table->foreign('gift_card_id')->references('id')->on('gift_cards')->onDelete('cascade');

            $table->foreignId('currency_id')->nullable()->constrained('currencies')->restrictOnDelete();

            // 1=credit, 2=debit, 3=expiry_debit (legacy direction)
            $table->tinyInteger('type')->default(1);
            $table->tinyInteger('entry_type')->nullable();

            $table->decimal('amount', 10, 2)->default('0.00');
            $table->decimal('balance_before', 10, 2)->nullable();
            $table->decimal('balance_after', 10, 2)->default('0.00');

            $table->string('idempotency_key')->nullable();
            $table->string('source_event_key')->nullable();

            // Polymorphic reference (order, refund, adjustment, etc.)
            $table->nullableMorphs('reference');

            $table->string('notes')->nullable();

            // Append-only ledger
            $table->timestamp('created_at')->useCurrent();

            $table->nullableMorphs('actor');
            $table->unsignedBigInteger('reverses_transaction_id')->nullable();
            $table->foreign('reverses_transaction_id')->references('id')->on('gift_card_transactions')->restrictOnDelete();
            $table->timestamp('effective_at')->nullable();
            $table->json('metadata')->nullable();

            $table->index(['tenant_id', 'gift_card_id']);
            $table->unique(['tenant_id', 'idempotency_key']);
            $table->unique(['tenant_id', 'source_event_key']);
            // Short name: default auto-name is exactly 64 chars; keep clear headroom.
            $table->index(
                ['tenant_id', 'gift_card_id', 'effective_at'],
                'gct_tenant_card_eff_idx'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('gift_card_transactions');
    }
};
