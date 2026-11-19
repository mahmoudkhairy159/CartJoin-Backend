<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bosta_remittance_lines', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('binding_id');
            $table->string('tracking_number', 90);
            $table->string('transfer_reference', 120);
            $table->string('source_hash', 64);
            $table->decimal('collected_amount', 10, 2);
            $table->decimal('fee_amount', 10, 2);
            $table->decimal('net_amount', 10, 2);
            $table->date('transferred_at');
            $table->unsignedTinyInteger('status');
            $table->unsignedTinyInteger('review_reason')->nullable();
            $table->unsignedBigInteger('matched_booking_id')->nullable();
            $table->unsignedBigInteger('order_id')->nullable();
            $table->unsignedBigInteger('payment_id')->nullable();
            $table->unsignedBigInteger('observation_id')->nullable();
            $table->unsignedBigInteger('submitted_by_id');
            $table->unsignedBigInteger('checked_by_id');
            $table->timestamp('checked_at');
            $table->timestamps();
            $table->unique(['tenant_id', 'binding_id', 'transfer_reference', 'tracking_number'], 'bosta_transfer_line');
            $table->unique(['tenant_id', 'matched_booking_id'], 'bosta_remitted_booking');
            $table->index(['tenant_id', 'status', 'id'], 'bosta_remittance_attention');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bosta_remittance_lines');
    }
};
