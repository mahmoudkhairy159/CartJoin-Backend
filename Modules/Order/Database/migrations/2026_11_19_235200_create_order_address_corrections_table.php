<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('order_address_corrections', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('order_id')->constrained('orders')->cascadeOnDelete();
            $table->unsignedBigInteger('actor_id');
            $table->uuid('command_id');
            $table->unsignedInteger('revision');
            $table->string('fingerprint', 64);
            $table->string('reason', 1000);
            $table->json('before_address');
            $table->json('address');
            $table->timestamp('created_at');

            $table->unique(['tenant_id', 'order_id', 'command_id'], 'order_address_correction_command');
            $table->unique(['tenant_id', 'order_id', 'revision'], 'order_address_correction_revision');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_address_corrections');
    }
};
