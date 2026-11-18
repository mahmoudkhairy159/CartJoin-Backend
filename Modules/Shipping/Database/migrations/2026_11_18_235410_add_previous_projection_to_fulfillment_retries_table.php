<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('shipment_fulfillment_projection_retries', fn (Blueprint $table) => $table->json('previous_projection')->nullable());
    }

    public function down(): void
    {
        Schema::table('shipment_fulfillment_projection_retries', fn (Blueprint $table) => $table->dropColumn('previous_projection'));
    }
};
