<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payout_sandbox_attempts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('payout_id')->constrained('payouts')->restrictOnDelete();
            $table->uuid('reference')->unique();
            $table->string('source_account', 100);
            $table->string('transfer_instrument', 100);
            $table->uuid('verification_version');
            $table->unsignedBigInteger('amount_minor');
            $table->unsignedTinyInteger('status');
            $table->string('provider_id', 128)->nullable()->unique();
            $table->unsignedBigInteger('provider_sequence')->default(0);
            $table->dateTime('first_send_at')->nullable();
            $table->dateTime('last_checked_at')->nullable();
            $table->timestamps();
            $table->unique(['tenant_id', 'payout_id'], 'payout_sandbox_scope_unique');
            $table->unique(['tenant_id', 'id'], 'payout_sandbox_owner_unique');
        });
        Schema::create('payout_sandbox_notifications', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('attempt_id');
            $table->unsignedBigInteger('sequence');
            $table->string('body_digest', 64);
            $table->dateTime('received_at');
            $table->foreign(['tenant_id', 'attempt_id'], 'payout_sandbox_notification_owner')
                ->references(['tenant_id', 'id'])->on('payout_sandbox_attempts')->cascadeOnDelete();
            $table->unique(['tenant_id', 'attempt_id', 'sequence'], 'payout_sandbox_notification_sequence');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payout_sandbox_notifications');
        Schema::dropIfExists('payout_sandbox_attempts');
    }
};
