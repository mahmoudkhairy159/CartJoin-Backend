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

            // Stable external identifier exposed to API consumers/replay tooling.
            $table->uuid('public_id')->unique();

            $table->unsignedBigInteger('tenant_id');
            $table->foreign('tenant_id')->references('id')->on('tenants')->onDelete('cascade');

            $table->unsignedBigInteger('tenant_webhook_id');
            $table->foreign('tenant_webhook_id')->references('id')->on('tenant_webhooks')->onDelete('cascade');

            // Idempotency key for a given webhook + logical event occurrence.
            $table->char('event_key', 64);

            $table->string('event_type');
            $table->unsignedTinyInteger('schema_version')->default(1);
            $table->timestamp('occurred_at');

            $table->json('payload')->nullable();
            // Canonical envelope actually signed and sent on the wire.
            $table->longText('payload_body');
            $table->unsignedBigInteger('signature_timestamp');

            // Closed set persisted as tinyInteger per project convention
            // (previously a native `status` enum: pending/delivered/failed).
            $table->unsignedTinyInteger('status')->default(1);
            $table->unsignedSmallInteger('http_status_code')->nullable();
            $table->text('response_body')->nullable();
            $table->string('last_error', 1000)->nullable();

            $table->unsignedTinyInteger('attempt_count')->default(0);
            $table->unsignedInteger('manual_replay_count')->default(0);
            $table->timestamp('next_retry_at')->nullable();
            $table->timestamp('first_attempted_at')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->timestamp('exhausted_at')->nullable();

            $table->timestamps();

            $table->unique(['tenant_webhook_id', 'event_key']);
            $table->index(['tenant_webhook_id', 'status']);
            $table->index(['status', 'next_retry_at']);
            $table->index(['tenant_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tenant_webhook_deliveries');
    }
};
