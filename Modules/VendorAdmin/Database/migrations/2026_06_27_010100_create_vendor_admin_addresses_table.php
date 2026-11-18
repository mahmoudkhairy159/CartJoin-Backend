<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Modules\VendorAdmin\App\Enums\VendorAdminAddressType;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vendor_admin_addresses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vendor_id')->constrained('vendors')->cascadeOnDelete();
            $table->foreignId('admin_id')->constrained('vendor_admins')->cascadeOnDelete();
            $table->tinyInteger('type')->default(VendorAdminAddressType::HOME->value);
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

            $table->index(['vendor_id', 'admin_id']);
            $table->unique('admin_id'); // enforces the VendorAdmin → VendorAdminAddress 1:1 relation
            $table->index('city_id');
            $table->index('state_id');
            $table->index('country_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vendor_admin_addresses');
    }
};
