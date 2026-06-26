<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Modules\Tenant\App\Enums\BranchAddressType;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('branch_addresses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained('tenant_branches')->cascadeOnDelete();
            $table->tinyInteger('type')->default(BranchAddressType::STORE->value);
            $table->string('label')->nullable();
            $table->string('phone')->nullable();
            $table->string('address');
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->unsignedBigInteger('city_id')->nullable();
            $table->unsignedBigInteger('state_id')->nullable();
            $table->unsignedBigInteger('country_id')->nullable();
            $table->string('postal_code')->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'branch_id']);
            $table->unique('branch_id'); // enforces the TenantBranch → BranchAddress 1:1 relation
            $table->index('city_id');
            $table->index('state_id');
            $table->index('country_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('branch_addresses');
    }
};
