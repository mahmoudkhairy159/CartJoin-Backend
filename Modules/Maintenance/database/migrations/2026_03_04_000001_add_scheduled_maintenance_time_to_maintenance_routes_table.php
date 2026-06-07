<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('maintenance_routes', function (Blueprint $table) {
            $table->timestamp('scheduled_maintenance_time')->nullable()->after('service_center_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('maintenance_routes', function (Blueprint $table) {
            $table->dropColumn('scheduled_maintenance_time');
        });
    }
};
