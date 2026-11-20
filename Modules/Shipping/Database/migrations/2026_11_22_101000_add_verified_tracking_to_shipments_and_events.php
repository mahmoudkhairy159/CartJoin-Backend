<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('shipments', function (Blueprint $table): void {
            $table->unsignedTinyInteger('verified_status')->nullable();
            $table->timestamp('verified_status_at')->nullable();
        });
        Schema::table('shipment_events', function (Blueprint $table): void {
            $table->unsignedTinyInteger('is_verified')->default(0);
            $table->unsignedTinyInteger('is_test')->default(0);
        });
    }

    public function down(): void
    {
        Schema::table('shipment_events', function (Blueprint $table): void {
            $table->dropColumn(['is_verified', 'is_test']);
        });
        Schema::table('shipments', function (Blueprint $table): void {
            $table->dropColumn(['verified_status', 'verified_status_at']);
        });
    }
};
