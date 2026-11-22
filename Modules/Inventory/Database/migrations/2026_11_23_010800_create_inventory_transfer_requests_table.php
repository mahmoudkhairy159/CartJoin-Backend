<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inventory_transfer_requests', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('request_key', 64);
            $table->unsignedBigInteger('variant_id');
            $table->unsignedBigInteger('from_location_id');
            $table->unsignedBigInteger('to_location_id');
            $table->unsignedInteger('quantity');
            $table->timestamps();
            $table->unique(['tenant_id', 'request_key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inventory_transfer_requests');
    }
};
