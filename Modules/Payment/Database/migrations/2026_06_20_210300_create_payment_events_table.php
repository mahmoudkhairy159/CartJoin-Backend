<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payment_events', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id')->nullable();
            $table->string('provider');
            $table->string('event_type');
            $table->string('provider_event_id')->nullable();
            $table->json('payload');
            $table->unsignedTinyInteger('processed')->default(0);
            $table->timestamp('processed_at')->nullable();
            $table->string('idempotency_key')->unique();
            $table->timestamp('created_at')->useCurrent();

            $table->foreign('tenant_id')->references('id')->on('tenants')->onDelete('cascade');

            $table->index(['tenant_id', 'provider', 'event_type']);
            $table->index('processed');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_events');
    }
};
