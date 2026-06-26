<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payouts', function (Blueprint $table) {
            $table->id();

            $table->unsignedBigInteger('tenant_id');
            $table->foreign('tenant_id')->references('id')->on('tenants')->onDelete('cascade');

            // Soft cross-module references — no FK constraints
            $table->unsignedBigInteger('vendor_id');
            $table->unsignedBigInteger('settlement_id')->nullable();

            $table->decimal('amount', 12, 2)->default(0);
            $table->unsignedBigInteger('currency_id');
            $table->foreign('currency_id')->references('id')->on('currencies')->onDelete('restrict');
            $table->string('provider')->nullable();
            $table->string('provider_reference')->nullable();

            $table->enum('status', ['pending', 'processing', 'paid', 'failed', 'cancelled'])->default('pending');

            $table->timestamp('paid_at')->nullable();

            $table->timestamps();

            $table->index(['tenant_id', 'vendor_id']);
            $table->index(['tenant_id', 'status']);
            $table->index('settlement_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payouts');
    }
};
