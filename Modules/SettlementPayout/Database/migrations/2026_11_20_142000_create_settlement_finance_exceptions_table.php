<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Modules\SettlementPayout\App\Enums\SettlementExceptionStatus;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('settlement_finance_exceptions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('vendor_id');
            $table->unsignedBigInteger('currency_id');
            $table->unsignedTinyInteger('reason');
            $table->unsignedTinyInteger('status')->default(SettlementExceptionStatus::OPEN->value);
            // Source references survive changes to the producer-owned records.
            $table->unsignedBigInteger('source_id');
            $table->unsignedBigInteger('order_id')->nullable();
            $table->unsignedBigInteger('order_item_id')->nullable();
            $table->dateTime('period_start')->nullable();
            $table->dateTime('period_end')->nullable();
            $table->dateTime('first_detected_at');
            $table->dateTime('last_detected_at');
            $table->timestamps();
            $table->unique(['tenant_id', 'vendor_id', 'currency_id', 'reason', 'source_id'], 'settlement_exceptions_source');
            $table->unique(['tenant_id', 'id'], 'settlement_exceptions_tenant_identity');
            $table->index(['tenant_id', 'status', 'id'], 'settlement_exceptions_status');
        });

        Schema::create('settlement_finance_exception_reviews', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('exception_id');
            $table->unsignedBigInteger('actor_id');
            $table->unsignedTinyInteger('action');
            $table->unsignedTinyInteger('resulting_status');
            $table->string('note', 1000);
            $table->timestamps();
            $table->index(['tenant_id', 'exception_id', 'id'], 'settlement_exception_reviews_scope');
            $table->foreign(['tenant_id', 'exception_id'], 'settlement_exception_reviews_owner')
                ->references(['tenant_id', 'id'])->on('settlement_finance_exceptions')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('settlement_finance_exception_reviews');
        Schema::dropIfExists('settlement_finance_exceptions');
    }
};
