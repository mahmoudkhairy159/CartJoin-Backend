<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tenant_webhook_replay_requests', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('tenant_webhook_delivery_id')->constrained('tenant_webhook_deliveries', indexName: 'twrr_delivery_fk')->cascadeOnDelete();
            $table->uuid('public_id')->unique();
            $table->char('idempotency_hash', 64)->nullable();
            $table->unsignedTinyInteger('status')->default(1);
            $table->nullableMorphs('requested_by', 'twrr_requester');
            $table->timestamp('next_dispatch_at')->nullable();
            $table->string('error', 1000)->nullable();
            $table->timestamps();
            $table->unique(['tenant_webhook_delivery_id', 'idempotency_hash'], 'twrr_idempotency');
            $table->index(['tenant_id', 'status', 'next_dispatch_at'], 'twrr_due');
        });
        Schema::table('tenant_webhook_delivery_attempts', function (Blueprint $table): void {
            $table->foreignId('replay_request_id')->nullable()->constrained('tenant_webhook_replay_requests', indexName: 'twda_replay_fk')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('tenant_webhook_delivery_attempts', function (Blueprint $table): void {
            $table->dropForeign('twda_replay_fk');
            $table->dropColumn('replay_request_id');
        });
        Schema::dropIfExists('tenant_webhook_replay_requests');
    }
};
