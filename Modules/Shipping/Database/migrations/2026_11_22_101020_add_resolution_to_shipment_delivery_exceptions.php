<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('shipment_delivery_exceptions', function (Blueprint $table): void {
            $table->unsignedBigInteger('assigned_to_id')->nullable();
            $table->timestamp('review_due_at')->nullable();
            $table->timestamp('next_attempt_at')->nullable();
            $table->timestamp('resolved_at')->nullable();
        });
        Schema::create('shipment_delivery_exception_commands', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('shipment_id')->constrained('shipments')->cascadeOnDelete();
            $table->foreignId('exception_id')->constrained('shipment_delivery_exceptions')->cascadeOnDelete();
            $table->uuid('request_key');
            $table->char('request_hash', 64);
            $table->unsignedTinyInteger('action');
            $table->unsignedBigInteger('actor_id');
            $table->unsignedBigInteger('assigned_to_id')->nullable();
            $table->timestamp('follow_up_at')->nullable();
            $table->text('reason');
            $table->timestamp('created_at');
            $table->unique(['shipment_id', 'request_key'], 'delivery_exception_command_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shipment_delivery_exception_commands');
        Schema::table('shipment_delivery_exceptions', function (Blueprint $table): void {
            $table->dropColumn(['assigned_to_id', 'review_due_at', 'next_attempt_at', 'resolved_at']);
        });
    }
};
