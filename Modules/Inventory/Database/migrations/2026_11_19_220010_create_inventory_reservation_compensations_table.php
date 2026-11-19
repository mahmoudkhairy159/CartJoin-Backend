<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inventory_reservation_compensations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('reservation_id')->constrained('inventory_reservations')->cascadeOnDelete();
            $table->string('operation_key', 100);
            $table->unsignedInteger('quantity');
            $table->timestamps();
            $table->unique(['reservation_id', 'operation_key'], 'inventory_reservation_compensation_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inventory_reservation_compensations');
    }
};
