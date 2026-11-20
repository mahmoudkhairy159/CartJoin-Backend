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
        Schema::create('settlement_payment_evidence', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->unsignedBigInteger('vendor_id');
            $table->foreignId('currency_id')->constrained('currencies')->restrictOnDelete();
            $table->foreignId('order_id')->constrained('orders')->restrictOnDelete();
            $table->foreignId('payment_id')->constrained('payments')->restrictOnDelete();
            $table->foreignId('refund_id')->nullable()->constrained('refunds')->restrictOnDelete();
            $table->unsignedBigInteger('reverses_id')->nullable();
            $table->unsignedTinyInteger('kind');
            $table->string('reference', 128);
            $table->string('evidence_sha256', 64);
            $table->string('case_reference', 128)->nullable();
            $table->string('provider_transaction_reference', 128)->nullable();
            $table->string('decision_key', 120)->nullable();
            $table->decimal('amount', 10, 2);
            $table->decimal('seller_effect', 10, 2)->default(0);
            $table->dateTime('effective_at');
            $table->dateTime('submitted_at');
            $table->unsignedBigInteger('submitted_by_id');
            $table->dateTime('reviewed_at')->nullable();
            $table->unsignedBigInteger('reviewed_by_id')->nullable();
            $table->unsignedTinyInteger('approved')->nullable();
            $table->text('review_note')->nullable();
            $table->dateTime('posted_at')->nullable();
            $table->unique(['tenant_id', 'reference'], 'settlement_payment_evidence_ref');
            $table->unique(['tenant_id', 'decision_key'], 'settlement_payment_evidence_decision');
            $table->index(['tenant_id', 'vendor_id', 'currency_id', 'posted_at', 'id'], 'settlement_payment_evidence_queue');
            $table->index(['tenant_id', 'order_id', 'kind'], 'settlement_payment_evidence_order');
            $table->foreign('reverses_id')->references('id')->on('settlement_payment_evidence')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        if (DB::table('settlement_payment_evidence')->exists()) {
            throw new RuntimeException('Settlement payment evidence contains retained financial records.');
        }

        Schema::dropIfExists('settlement_payment_evidence');
    }
};
