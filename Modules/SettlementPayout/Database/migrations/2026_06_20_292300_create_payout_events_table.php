<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payout_events', function (Blueprint $table) {
            $table->id();

            $table->unsignedBigInteger('tenant_id');
            $table->foreign('tenant_id')->references('id')->on('tenants')->onDelete('cascade');

            $table->unsignedBigInteger('payout_id');
            $table->foreign('payout_id')->references('id')->on('payouts')->onDelete('cascade');

            // PayoutEventType enum (int-backed): created=1, processing=2, ...
            // @see \Modules\SettlementPayout\App\Enums\PayoutEventType
            $table->unsignedTinyInteger('event_type');
            $table->timestamp('occurred_at')->nullable();
            $table->json('payload')->nullable();

            // PayoutEventProcessingStatus enum (int-backed): processed=1, ignored=2, failed=3.
            // @see \Modules\SettlementPayout\App\Enums\PayoutEventProcessingStatus
            $table->unsignedTinyInteger('processing_status')->default(1);
            $table->timestamp('processed_at')->nullable();
            $table->text('failure_message')->nullable();

            $table->string('idempotency_key')->unique();

            $table->timestamp('created_at')->useCurrent();

            $table->index(['tenant_id', 'payout_id']);
            $table->index(['tenant_id', 'event_type']);
            $table->index(['tenant_id', 'payout_id', 'processing_status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payout_events');
    }
};
