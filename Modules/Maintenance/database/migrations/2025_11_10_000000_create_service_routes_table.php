<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Modules\Maintenance\App\Enums\ServiceRoute\ServiceRouteStatusEnum;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('service_routes', function (Blueprint $table) {
            $table->id();
            $table->tinyInteger('type'); // ServiceRouteTypeEnum
            $table->tinyInteger('status')->default(ServiceRouteStatusEnum::IN_PROGRESS->value);

            $table->foreignId('driver_id')->constrained('drivers')->cascadeOnDelete();
            $table->foreignId('vehicle_id')->nullable()->constrained('vehicles')->nullOnDelete();

            $table->nullableMorphs('destination'); // destination_type, destination_id

            $table->timestamp('started_at')->nullable();
            $table->decimal('start_latitude', 10, 7)->nullable();
            $table->decimal('start_longitude', 10, 7)->nullable();
            $table->integer('start_kilometers')->nullable();
            $table->unsignedSmallInteger('start_fuel_level')->nullable(); // 0..100
            $table->string('start_odometer_image')->nullable();

            $table->timestamp('ended_at')->nullable();
            $table->decimal('end_latitude', 10, 7)->nullable();
            $table->decimal('end_longitude', 10, 7)->nullable();
            $table->integer('end_kilometers')->nullable();
            $table->unsignedSmallInteger('end_fuel_level')->nullable(); // 0..100
            $table->string('end_odometer_image')->nullable();

            $table->string('fuel_receipt_image')->nullable();
            $table->string('gas_pump_image')->nullable();
            $table->text('notes')->nullable();

            $table->timestamps();

            $table->index(['driver_id', 'status', 'type']);
            $table->index(['vehicle_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('service_routes');
    }
};
