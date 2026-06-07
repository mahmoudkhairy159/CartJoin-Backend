<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Modules\Vehicle\App\Enums\VehicleStatusEnum;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vehicles', function (Blueprint $table) {
            $table->id();
            // The driver who keeps the car with him at night
            $table->foreignId('driver_id')->nullable()->constrained('drivers')->nullOnDelete();
            $table->foreignId('vehicle_brand_id')->nullable()->constrained('vehicle_brands')->nullOnDelete();
            $table->foreignId('vehicle_model_id')->nullable()->constrained('vehicle_models')->nullOnDelete();
            $table->foreignId('vehicle_model_type_id')->nullable()->constrained('vehicle_model_types')->nullOnDelete();
            $table->foreignId('country_id')->nullable()->constrained('countries')->nullOnDelete();
            $table->year('year');
            $table->tinyInteger('body_type')->nullable();
            $table->tinyInteger('fuel_type')->nullable();
            $table->tinyInteger('gearbox')->nullable(); // Added gearbox
            $table->tinyInteger('status')->default(VehicleStatusEnum::ACTIVE->value);
            $table->string('base_image')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('admins')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('admins')->nullOnDelete();
            // NOTE: Vehicles belong to MAIN COMPANY, not tenants
            // This allows main company to manage all vehicles centrally
            $table->string('plate_number')->unique();
            $table->integer('capacity');
            $table->date('insurance_expiry');
            $table->date('registration_expiry');
            $table->integer('current_mileage')->default(0);
            $table->timestamps();

            // Add indexes for performance
            $table->index(['body_type']);
            $table->index(['status']);
            $table->index(['plate_number']);

            // Composite indexes
            $table->index(['vehicle_brand_id', 'vehicle_model_id', 'vehicle_model_type_id', 'country_id', 'status', 'year'], 'idx_full_query');

        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vehicles');
    }
};
