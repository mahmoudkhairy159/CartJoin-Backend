<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('settlement_lines', function (Blueprint $table) {
            $table->id();

            $table->unsignedBigInteger('tenant_id');
            $table->foreign('tenant_id')->references('id')->on('tenants')->onDelete('cascade');

            $table->unsignedBigInteger('vendor_id')->nullable();

            $table->foreignId('currency_id')
                ->nullable()
                ->constrained('currencies')
                ->restrictOnDelete();

            $table->unsignedBigInteger('settlement_id');
            $table->foreign('settlement_id')->references('id')->on('settlements')->onDelete('cascade');

            // Polymorphic source (order_item_commission, refund, adjustment, payout_fee, etc.)
            $table->nullableMorphs('source');

            $table->decimal('amount', 12, 2)->default(0);

            // SettlementLineType enum (int-backed): sale=1, commission=2, ...
            // @see \Modules\SettlementPayout\App\Enums\SettlementLineType
            $table->unsignedTinyInteger('line_type')->default(2);

            $table->string('source_event_key', 191)->nullable();
            $table->timestamp('effective_at')->nullable();
            $table->foreignId('original_settlement_line_id')
                ->nullable()
                ->constrained('settlement_lines')
                ->nullOnDelete();
            $table->string('description')->nullable();
            $table->json('metadata')->nullable();

            $table->timestamps();

            $table->index(['tenant_id', 'settlement_id']);
            $table->unique(['tenant_id', 'source_event_key'], 'settlement_lines_source_unique');
            $table->index(['tenant_id', 'settlement_id', 'line_type']);
            $table->index(
                ['tenant_id', 'vendor_id', 'currency_id', 'effective_at'],
                'settlement_lines_tvce_idx'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('settlement_lines');
    }
};
