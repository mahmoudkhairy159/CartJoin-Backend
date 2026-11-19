<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bosta_statement_batches', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('binding_id');
            $table->unsignedTinyInteger('version');
            $table->string('statement_reference', 120);
            $table->char('statement_key', 64);
            $table->char('source_hash', 64);
            $table->unsignedBigInteger('submitted_by_id');
            $table->timestamp('created_at');
            $table->unique(['tenant_id', 'binding_id', 'statement_key'], 'bosta_statement_batch_source');
        });

        Schema::create('bosta_statement_entries', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('binding_id');
            $table->foreignId('batch_id')->constrained('bosta_statement_batches')->cascadeOnDelete();
            $table->string('line_reference', 120);
            $table->char('source_key', 64);
            $table->char('source_hash', 64);
            $table->string('tracking_number', 90);
            $table->date('occurred_at');
            $table->char('currency', 3);
            $table->unsignedTinyInteger('type');
            $table->decimal('amount', 10, 2);
            $table->timestamp('created_at');
            $table->unique(['tenant_id', 'binding_id', 'source_key'], 'bosta_statement_entry_source');
        });

        Schema::create('bosta_statement_batch_entries', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('batch_id')->constrained('bosta_statement_batches')->cascadeOnDelete();
            $table->foreignId('entry_id')->constrained('bosta_statement_entries')->cascadeOnDelete();
            $table->unsignedSmallInteger('position');
            $table->unique(['batch_id', 'entry_id'], 'bosta_statement_batch_entry');
        });

        Schema::create('bosta_statement_allocations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('binding_id');
            $table->foreignId('entry_id')->unique()->constrained('bosta_statement_entries')->cascadeOnDelete();
            $table->unsignedBigInteger('booking_id');
            $table->unsignedBigInteger('shipment_id');
            $table->unsignedBigInteger('order_id');
            $table->unsignedBigInteger('payment_id');
            $table->unsignedBigInteger('observation_id');
            $table->timestamp('created_at');
            $table->index(['tenant_id', 'binding_id', 'booking_id'], 'bosta_statement_booking_allocations');
        });

        Schema::create('bosta_statement_reviews', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('binding_id');
            $table->foreignId('batch_id')->constrained('bosta_statement_batches')->cascadeOnDelete();
            $table->foreignId('entry_id')->nullable()->constrained('bosta_statement_entries')->cascadeOnDelete();
            $table->unsignedBigInteger('booking_id')->nullable();
            $table->unsignedBigInteger('shipment_id')->nullable();
            $table->unsignedBigInteger('order_id')->nullable();
            $table->unsignedBigInteger('payment_id')->nullable();
            $table->string('tracking_number', 90);
            $table->char('currency', 3);
            $table->decimal('expected_amount', 10, 2)->nullable();
            $table->decimal('transfer_amount', 10, 2)->nullable();
            $table->decimal('variance_amount', 10, 2)->nullable();
            $table->unsignedTinyInteger('reason')->nullable();
            $table->timestamp('created_at');
            $table->index(['tenant_id', 'binding_id', 'booking_id', 'entry_id', 'id'], 'bosta_statement_latest_booking_review');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bosta_statement_reviews');
        Schema::dropIfExists('bosta_statement_allocations');
        Schema::dropIfExists('bosta_statement_batch_entries');
        Schema::dropIfExists('bosta_statement_entries');
        Schema::dropIfExists('bosta_statement_batches');
    }
};
