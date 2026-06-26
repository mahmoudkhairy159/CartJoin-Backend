<?php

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

            $table->string('event_type');
            $table->json('payload')->nullable();

            $table->string('idempotency_key')->unique();

            $table->timestamp('created_at')->useCurrent();

            $table->index(['tenant_id', 'payout_id']);
            $table->index(['tenant_id', 'event_type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payout_events');
    }
};
