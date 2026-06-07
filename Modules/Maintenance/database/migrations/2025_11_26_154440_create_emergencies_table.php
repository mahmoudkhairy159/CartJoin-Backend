<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Modules\Maintenance\App\Enums\Emergency\EmergencyPriority;
use Modules\Maintenance\App\Enums\Emergency\EmergencyStatus;
use Modules\Maintenance\App\Enums\Emergency\EmergencyType;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('emergencies', function (Blueprint $table) {
            $table->id();
            $table->foreignId('trip_id')->nullable()->constrained('trips')->nullOnDelete();
            $table->foreignId('driver_id')->constrained()->cascadeOnDelete();
            $table->foreignId('vehicle_id')->nullable()->constrained()->nullOnDelete();
            $table->string('emergency_code')->unique();
            $table->tinyInteger('type')->default(EmergencyType::MEDICAL->value); // 1: MEDICAL, 2: vehicle, 3: OTHER
            $table->text('description');
            $table->decimal('latitude', 10, 8);
            $table->decimal('longitude', 11, 8);
            $table->string('address')->nullable();
            $table->tinyInteger('status')->default(EmergencyStatus::OPEN->value); // 1: OPEN, 2: ACKNOWLEDGED, 3: IN_PROGRESS, 4: RESOLVED
            $table->tinyInteger('priority')->default(EmergencyPriority::MEDIUM->value); // 1: LOW, 2: MEDIUM, 3: HIGH, 4: CRITICAL
            $table->foreignId('replacement_driver_id')->nullable()->constrained('drivers')->nullOnDelete();
            $table->foreignId('replacement_vehicle_id')->nullable()->constrained('vehicles')->nullOnDelete();
            $table->foreignId('service_center_id')->nullable()->constrained('service_centers')->nullOnDelete();
            $table->foreignId('maintenance_route_id')->nullable()->constrained('maintenance_routes')->nullOnDelete();
            $table->tinyInteger('support_type')->nullable(); // 1: mechanic, 2: medical, 3: Driver, 4: Other
            $table->string('support_name')->nullable();
            $table->string('support_phone')->nullable();
            $table->string('attachment')->nullable();
            $table->timestamp('reported_at');
            $table->timestamp('acknowledged_at')->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('admins')->nullOnDelete();
            $table->timestamps();

            $table->index(['trip_id', 'emergency_code']);
            $table->index(['driver_id', 'emergency_code']);
            $table->index(['vehicle_id', 'emergency_code']);
            $table->index(['service_center_id', 'emergency_code']);
            $table->index(['maintenance_route_id', 'emergency_code']);
            $table->index(['replacement_driver_id', 'emergency_code']);
            $table->index(['replacement_vehicle_id', 'emergency_code']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('emergencies');
    }
};
