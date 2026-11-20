<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('settlements', function (Blueprint $table) {
            $table->id();

            $table->string('settlement_number', 64)->nullable();

            $table->unsignedBigInteger('tenant_id');
            $table->foreign('tenant_id')->references('id')->on('tenants')->onDelete('cascade');

            // vendor_id is a soft cross-module reference (vendors table) — no FK
            $table->unsignedBigInteger('vendor_id');

            $table->foreignId('currency_id')
                ->constrained('currencies')
                ->restrictOnDelete();

            $table->date('period_start');
            $table->date('period_end');

            $table->decimal('gross_amount', 12, 2)->default(0);
            $table->decimal('commission_amount', 12, 2)->default(0);
            $table->decimal('net_amount', 12, 2)->default(0);

            $table->decimal('carry_forward_amount', 12, 2)->default('0.00');
            $table->json('settings_snapshot')->nullable();
            $table->char('calculation_hash', 64)->nullable();

            // SettlementStatus enum (int-backed): generating=1, closed=2, ...
            // @see \Modules\SettlementPayout\App\Enums\SettlementStatus
            $table->unsignedTinyInteger('status')->default(1);

            $table->timestamp('closed_at')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->text('approval_note')->nullable();
            $table->nullableMorphs('approved_by');
            $table->timestamp('disputed_at')->nullable();
            $table->text('dispute_reason')->nullable();
            $table->nullableMorphs('disputed_by');
            $table->timestamp('paid_at')->nullable();
            $table->string('failure_reason')->nullable();

            $table->timestamps();

            $table->index(['tenant_id', 'vendor_id']);
            $table->index(['tenant_id', 'status']);
            $table->index(['tenant_id', 'period_start', 'period_end']);
            $table->index(['tenant_id', 'period_end'], 'settlements_tenant_period_end_idx');
            $table->index('period_end', 'settlements_admin_period_end_idx');
            $table->unique(['tenant_id', 'settlement_number']);
            $table->unique(
                ['tenant_id', 'vendor_id', 'currency_id', 'period_start', 'period_end'],
                'settlements_period_unique'
            );
            $table->index(['tenant_id', 'vendor_id', 'currency_id', 'status']);
            $table->index(['tenant_id', 'status', 'period_end']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('settlements');
    }
};
