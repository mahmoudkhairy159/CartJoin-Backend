<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tenant_webhooks', function (Blueprint $table) {
            $table->id();

            $table->unsignedBigInteger('tenant_id');
            $table->foreign('tenant_id')->references('id')->on('tenants')->onDelete('cascade');

            $table->string('url');
            // Encrypted shared secret used to sign outbound payloads (HMAC-SHA256).
            // Always populated (never null) — every webhook is issued a secret.
            $table->text('secret');

            // JSON array of subscribed event names (e.g. order.placed, user.registered)
            $table->json('events')->nullable();

            $table->unsignedTinyInteger('is_active')->default(1);

            // Consecutive-failure tracking used to auto-disable misbehaving endpoints.
            $table->timestamp('failure_started_at')->nullable();
            $table->unsignedInteger('consecutive_failures')->default(0);
            $table->timestamp('disabled_at')->nullable();
            $table->timestamp('blocked_at')->nullable();
            $table->foreignId('blocked_by_admin_id')->nullable()->constrained('admins')->nullOnDelete();
            $table->string('block_reason', 500)->nullable();
            $table->timestamp('secret_last_rotated_at')->nullable();

            $table->timestamp('last_triggered_at')->nullable();
            $table->unsignedSmallInteger('last_status_code')->nullable();

            $table->timestamps();

            $table->index(['tenant_id', 'is_active']);
            $table->index(['is_active', 'failure_started_at']);
            $table->index('blocked_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tenant_webhooks');
    }
};
