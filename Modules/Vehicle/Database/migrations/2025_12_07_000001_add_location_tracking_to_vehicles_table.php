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
        Schema::table('vehicles', function (Blueprint $table) {
            $table->decimal('current_latitude', 10, 8)->nullable()->after('current_mileage')->comment('Current vehicle latitude');
            $table->decimal('current_longitude', 11, 8)->nullable()->after('current_latitude')->comment('Current vehicle longitude');
            $table->timestamp('current_fix_at')->nullable()->after('current_longitude')->comment('Timestamp of last GPS fix');

            // Index for location queries (finding vehicles near a location)
            $table->index(['current_latitude', 'current_longitude'], 'idx_vehicles_current_location');

            // Index for finding recently updated vehicle locations
            $table->index('current_fix_at', 'idx_vehicles_current_fix_at');

            // Composite index for active vehicles with recent location updates
            $table->index(['status', 'current_fix_at'], 'idx_vehicles_status_fix_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('vehicles', function (Blueprint $table) {
            $table->dropIndex('idx_vehicles_current_location');
            $table->dropIndex('idx_vehicles_current_fix_at');
            $table->dropIndex('idx_vehicles_status_fix_at');

            $table->dropColumn(['current_latitude', 'current_longitude', 'current_fix_at']);
        });
    }
};
