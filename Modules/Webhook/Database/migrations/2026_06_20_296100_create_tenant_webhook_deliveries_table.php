<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tenant_webhook_deliveries', function (Blueprint $table) {
            $table->id();

            $table->unsignedBigInteger('tenant_id');
            $table->foreign('tenant_id')->references('id')->on('tenants')->onDelete('cascade');

            $table->unsignedBigInteger('tenant_webhook_id');
            $table->foreign('tenant_webhook_id')->references('id')->on('tenant_webhooks')->onDelete('cascade');

            $table->string('event_type');
            $table->json('payload')->nullable();

            $table->enum('status', ['pending', 'delivered', 'failed'])->default('pending');
            $table->unsignedSmallInteger('http_status_code')->nullable();
            $table->text('response_body')->nullable();

            $table->unsignedTinyInteger('attempt_count')->default(0);
            $table->timestamp('next_retry_at')->nullable();
            $table->timestamp('delivered_at')->nullable();

            $table->timestamps();

            $table->index(['tenant_webhook_id', 'status']);
            $table->index(['status', 'next_retry_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tenant_webhook_deliveries');
    }
};
