<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The `tenant_webhooks` and `tenant_webhook_deliveries` schema changes this
 * migration originally carried (hardened secret storage, replay/idempotency
 * columns, status persisted as tinyInteger, etc.) have been merged directly
 * into their respective CREATE migrations:
 *  - 2026_06_20_296000_create_tenant_webhooks_table.php
 *  - 2026_06_20_296100_create_tenant_webhook_deliveries_table.php
 *
 * `tenant_webhook_delivery_attempts` has no separate CREATE migration, so its
 * table definition remains here.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tenant_webhook_delivery_attempts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('tenant_webhook_delivery_id');
            $table->foreign('tenant_webhook_delivery_id', 'twda_delivery_id_foreign')
                ->references('id')
                ->on('tenant_webhook_deliveries')
                ->cascadeOnDelete();
            $table->unsignedInteger('attempt_number');
            $table->unsignedTinyInteger('trigger');
            $table->nullableMorphs('requested_by', 'twda_requested_by_index');
            $table->unsignedSmallInteger('http_status_code')->nullable();
            $table->text('response_body')->nullable();
            $table->string('error', 1000)->nullable();
            $table->timestamp('started_at');
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
            $table->unique(['tenant_webhook_delivery_id', 'attempt_number'], 'webhook_attempt_number_unique');
            $table->index(['tenant_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tenant_webhook_delivery_attempts');
    }
};
