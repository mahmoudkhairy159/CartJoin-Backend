<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Modules\Maintenance\App\Enums\MaintenanceRoute\MaintenanceRouteStatusEnum;
use Modules\Maintenance\App\Enums\ServiceCenter\ServiceType;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('maintenance_routes', function (Blueprint $table) {
            $table->id();
            $table->tinyInteger('type')->default(ServiceType::PERIODIC->value);
            $table->tinyInteger('status')->default(MaintenanceRouteStatusEnum::IN_PROGRESS->value);

            $table->foreignId('driver_id')->constrained('drivers')->cascadeOnDelete();
            $table->foreignId('vehicle_id')->nullable()->constrained('vehicles')->nullOnDelete();

            $table->foreignId('service_center_id')->nullable()->constrained('service_centers')->nullOnDelete();

            $table->timestamp('started_at')->nullable();
            $table->decimal('start_latitude', 10, 7)->nullable();
            $table->decimal('start_longitude', 10, 7)->nullable();
            $table->integer('start_kilometers')->nullable();
            $table->string('start_odometer_image')->nullable();

            $table->timestamp('ended_at')->nullable();
            $table->decimal('end_latitude', 10, 7)->nullable();
            $table->decimal('end_longitude', 10, 7)->nullable();
            $table->integer('end_kilometers')->nullable();
            $table->string('end_odometer_image')->nullable();

            $table->string('maintenance_receipt_image')->nullable();
            $table->tinyInteger('reject_reason')->nullable();
            $table->text('notes')->nullable();

            $table->foreignId('reviewed_by')->nullable()->constrained('admins')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();

            $table->nullableMorphs('created_by'); // creates created_by_id, created_by_type

            $table->timestamps();

            $table->index(['driver_id', 'status', 'type']);
            $table->index(['vehicle_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('maintenance_routes');
    }
};
