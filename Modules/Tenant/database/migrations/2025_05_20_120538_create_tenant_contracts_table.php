<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $this->createTenantContractsTable();
        $this->createTenantContractBranchesTable();
        $this->createTenantContractSupervisorsTable();
        $this->createContractVehicleTypesTable();
        $this->createContractAdditionalRequestsTable();
        $this->createContractAdditionalRequestTranslationsTable();
    }

    public function down(): void
    {
        Schema::dropIfExists('contract_additional_request_translations');
        Schema::dropIfExists('contract_additional_requests');
        Schema::dropIfExists('contract_vehicle_types');
        Schema::dropIfExists('tenant_contract_supervisors');
        Schema::dropIfExists('tenant_contract_branches');
        Schema::dropIfExists('tenant_contracts');
    }

    private function createTenantContractsTable(): void
    {
        Schema::create('tenant_contracts', function (Blueprint $table) {
            $table->id();
            $table->string('code')->unique();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();

            /* Contract parameters */
            $table->tinyInteger('contract_type');
            $table->unsignedInteger('number_of_routes')->default(0);
            $table->tinyInteger('payment_terms');
            /* End of Contract parameters */

            /* Transportation parameters */
            $table->unsignedInteger('driver_stop_seconds')->default(0);
            $table->unsignedInteger('cancellation_minutes')->default(0);
            $table->unsignedInteger('confirmation_hours')->default(0);
            /* Transportation parameters */

            /* Dynamic request parameters */
            $table->tinyInteger('allow_dynamic_requests')->default(1);
            $table->tinyInteger('allow_unlimited_dynamic_requests')->default(0);
            $table->unsignedInteger('dynamic_requests_count')->default(0);
            $table->unsignedInteger('dynamic_driver_stop_seconds')->default(0);
            $table->tinyInteger('allow_unlimited_dynamic_driver_stop_seconds')->default(0);
            $table->unsignedInteger('dynamic_cancellation_minutes')->default(0);
            $table->tinyInteger('allow_cancel_of_dynamic_requests')->default(0);
            /* End of Dynamic request parameters */

            /* Additional request parameters */
            $table->tinyInteger('allow_additional_requests')->default(1);
            $table->tinyInteger('allow_unlimited_additional_requests')->default(0);
            $table->tinyInteger('additional_requests_count')->default(0);
            $table->unsignedInteger('additional_driver_stop_seconds')->default(0);
            $table->tinyInteger('allow_unlimited_additional_driver_stop_seconds')->default(0);
            $table->unsignedInteger('additional_cancellation_minutes')->default(0);
            $table->tinyInteger('allow_cancel_of_additional_requests')->default(0);
            /* End of Additional request parameters */

            /* Contract duration */
            $table->date('start_date')->nullable();
            $table->date('end_date')->nullable();

            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();

            $table->index('tenant_id');
            $table->index('contract_type');
            $table->index('created_by');
            $table->index('updated_by');
        });
    }

    private function createTenantContractBranchesTable(): void
    {
        Schema::create('tenant_contract_branches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_contract_id')->constrained('tenant_contracts')->cascadeOnDelete();
            $table->foreignId('tenant_branch_id')->constrained('tenant_branches')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['tenant_contract_id', 'tenant_branch_id'], 'tcb_contract_branch_unique');
            $table->index('tenant_contract_id');
            $table->index('tenant_branch_id');
        });
    }

    private function createTenantContractSupervisorsTable(): void
    {
        Schema::create('tenant_contract_supervisors', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_contract_id')->constrained('tenant_contracts')->cascadeOnDelete();
            $table->foreignId('admin_id')->constrained('admins')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['tenant_contract_id', 'admin_id'], 'tcs_contract_admin_unique');
            $table->index('tenant_contract_id');
            $table->index('admin_id');
        });
    }

    private function createContractVehicleTypesTable(): void
    {
        Schema::create('contract_vehicle_types', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_contract_id')->constrained('tenant_contracts')->cascadeOnDelete();
            $table->tinyInteger('section');
            $table->foreignId('vehicle_model_id')->constrained('vehicle_models')->cascadeOnDelete();
            $table->year('year_from')->nullable();
            $table->year('year_to')->nullable();
            $table->unsignedInteger('capacity')->default(0);
            $table->timestamps();

            $table->index('tenant_contract_id');
            $table->index('vehicle_model_id');
        });
    }

    private function createContractAdditionalRequestsTable(): void
    {
        Schema::create('contract_additional_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_contract_id')->constrained('tenant_contracts')->cascadeOnDelete();

            $table->decimal('pickup_latitude', 10, 8)->nullable();
            $table->decimal('pickup_longitude', 11, 8)->nullable();
            $table->string('pickup_address')->nullable();

            $table->decimal('destination_latitude', 10, 8)->nullable();
            $table->decimal('destination_longitude', 11, 8)->nullable();
            $table->string('destination_address')->nullable();

            $table->decimal('allowed_km', 10, 2);
            $table->decimal('allowed_hours', 8, 2);
            $table->decimal('extra_km_price', 10, 2);
            $table->decimal('extra_hour_price', 8, 2);
            $table->decimal('fixed_price', 10, 2);

            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();

            $table->index('tenant_contract_id');
            $table->index('created_by');
            $table->index('updated_by');
        });
    }

    private function createContractAdditionalRequestTranslationsTable(): void
    {
        Schema::create('contract_additional_request_translations', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('contract_additional_request_id');
            $table->string('locale', 10);
            $table->string('name')->nullable();
            $table->string('pickup_name')->nullable();
            $table->string('destination_name')->nullable();

            $table->foreign('contract_additional_request_id', 'cart_request_fk')
                ->references('id')
                ->on('contract_additional_requests')
                ->cascadeOnDelete();

            $table->unique(['contract_additional_request_id', 'locale'], 'cart_request_locale_unique');
        });
    }
};
